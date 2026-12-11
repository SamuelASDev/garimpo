<?php

namespace Tests\Feature;

use App\Enums\ResumeModel;
use App\Mcp\Servers\GarimpoServer;
use App\Mcp\Tools\DeleteAlert;
use App\Mcp\Tools\DeleteApplication;
use App\Mcp\Tools\DeleteTailoredResume;
use App\Mcp\Tools\DeleteVariant;
use App\Mcp\Tools\GetJob;
use App\Mcp\Tools\GetResume;
use App\Mcp\Tools\ListAlerts;
use App\Mcp\Tools\SaveAlert;
use App\Mcp\Tools\SaveJobDescription;
use App\Mcp\Tools\SaveVariant;
use App\Mcp\Tools\SearchJobs;
use App\Mcp\Tools\SetResumeModel;
use App\Models\JobPosting;
use App\Models\ResumeTailoring;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Tudo o que a pessoa faz no site também dá para fazer pela IA conectada (MCP), sempre só nos dados dela. */
class McpCoverageTest extends TestCase
{
    use RefreshDatabase;

    private const JOB_TEXT = 'Vaga de Analista de Suporte Júnior. Atividades: atendimento a usuários, manutenção de computadores, '
        .'configuração de redes locais e impressoras. Requisitos: Windows, Linux, Active Directory e boa comunicação. Diferencial: inglês.';

    private function job(array $attributes = []): JobPosting
    {
        return JobPosting::create([
            'source' => 'gupy', 'url' => 'https://x.test/'.uniqid(), 'fingerprint' => uniqid(), 'title' => 'Dev PHP',
            'company' => 'Acme', 'description' => 'Resumo curto.', 'posted_at' => now(), ...$attributes,
        ]);
    }

    public function test_variant_with_a_pasted_job_is_created_read_updated_and_deleted_by_the_connected_ai(): void
    {
        $user = User::factory()->create();
        $data = ['nome' => 'Fulano', 'habilidades_tecnicas' => ['Windows']];

        GarimpoServer::actingAs($user)->tool(SaveVariant::class, ['name' => 'Suporte', 'job_description' => self::JOB_TEXT, 'data' => $data])->assertOk();
        $variant = $user->resumeVariants()->sole();
        $this->assertSame(self::JOB_TEXT, $variant->job_description);

        GarimpoServer::actingAs($user)->tool(GetResume::class, ['variant_id' => $variant->id])->assertOk()->assertSee('Active Directory');

        // Atualizar só os dados mantém o currículo.
        $html = $variant->html;
        GarimpoServer::actingAs($user)->tool(SaveVariant::class, ['variant_id' => $variant->id, 'description' => 'Destacar atendimento'])->assertOk();
        $this->assertSame($html, $variant->fresh()->html);
        $this->assertSame('Destacar atendimento', $variant->fresh()->description);
        $this->assertSame(self::JOB_TEXT, $variant->fresh()->job_description);

        $other = User::factory()->create()->resumeVariants()->create(['name' => 'Alheia', 'html' => '<p>x</p>']);
        GarimpoServer::actingAs($user)->tool(DeleteVariant::class, ['variant_id' => $other->id])->assertHasErrors();
        GarimpoServer::actingAs($user)->tool(DeleteVariant::class, ['variant_id' => $variant->id])->assertOk();
        $this->assertSame(0, $user->resumeVariants()->count());
        $this->assertNotNull($other->fresh());
    }

    public function test_pasted_job_in_a_variant_is_what_the_site_ai_compares_with(): void
    {
        $user = User::factory()->create(['ai_consent_at' => now()]);
        $variant = $user->resumeVariants()->create(['name' => 'Suporte', 'html' => '<p>Windows</p>']);
        $this->actingAs($user)->patch(route('variants.details', $variant), ['name' => 'Suporte', 'job_description' => self::JOB_TEXT])->assertRedirect();

        config(['services.groq.key' => 'teste', 'services.gemini.key' => null, 'services.openrouter.key' => null]);
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['recomendacoes' => []])]]]])]);
        $this->actingAs($user)->postJson(route('variants.suggestions', $variant))->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->body(), 'Active Directory'));
        $this->actingAs($user)->get(route('variants.edit', $variant))->assertSee('Vaga colada');
    }

    public function test_model_tailored_resume_and_job_description_via_mcp(): void
    {
        $user = User::factory()->create();
        $job = $this->job();

        GarimpoServer::actingAs($user)->tool(SetResumeModel::class, ['model' => 'classico'])->assertOk();
        $this->assertSame(ResumeModel::Classico, $user->fresh()->resume_model);
        GarimpoServer::actingAs($user)->tool(SetResumeModel::class, ['model' => 'outro'])->assertHasErrors();

        GarimpoServer::actingAs($user)->tool(SaveJobDescription::class, ['job_id' => $job->id, 'description' => 'curto'])->assertHasErrors();
        GarimpoServer::actingAs($user)->tool(SaveJobDescription::class, ['job_id' => $job->id, 'description' => self::JOB_TEXT])->assertOk();
        GarimpoServer::actingAs($user)->tool(GetJob::class, ['job_id' => $job->id])->assertSee('Active Directory');
        GarimpoServer::actingAs(User::factory()->create())->tool(GetJob::class, ['job_id' => $job->id])->assertDontSee('Active Directory');
        GarimpoServer::actingAs($user)->tool(SaveJobDescription::class, ['job_id' => $job->id, 'remove' => true])->assertOk();
        GarimpoServer::actingAs($user)->tool(GetJob::class, ['job_id' => $job->id])->assertDontSee('Active Directory');

        ResumeTailoring::create(['user_id' => $user->id, 'job_posting_id' => $job->id, 'content' => '<p>x</p>', 'generated_by' => 'mcp']);
        GarimpoServer::actingAs(User::factory()->create())->tool(DeleteTailoredResume::class, ['job_id' => $job->id])->assertHasErrors();
        GarimpoServer::actingAs($user)->tool(DeleteTailoredResume::class, ['job_id' => $job->id])->assertOk();
        $this->assertSame(0, ResumeTailoring::count());
    }

    public function test_alerts_applications_and_search_filters_via_mcp(): void
    {
        $user = User::factory()->create();
        $this->job(['title' => 'Dev Remoto', 'work_mode' => 'remoto', 'state' => 'SP']);
        $this->job(['title' => 'Dev Presencial', 'work_mode' => 'presencial', 'state' => 'MS']);

        GarimpoServer::actingAs($user)->tool(SearchJobs::class, ['mode' => 'presencial', 'state' => 'MS'])
            ->assertSee('Dev Presencial')->assertDontSee('Dev Remoto');

        GarimpoServer::actingAs($user)->tool(SaveAlert::class, ['tech' => ['PHP', 'Inexistente'], 'remote' => true])->assertOk();
        $alert = $user->jobAlerts()->sole();
        $this->assertSame(['tech' => ['PHP'], 'remote' => true], $alert->filters); // só filtros conhecidos
        GarimpoServer::actingAs($user)->tool(ListAlerts::class)->assertSee('PHP');
        GarimpoServer::actingAs($user)->tool(SaveAlert::class, ['alert_id' => $alert->id, 'active' => false])->assertOk();
        $this->assertFalse($alert->fresh()->active);
        GarimpoServer::actingAs(User::factory()->create())->tool(DeleteAlert::class, ['alert_id' => $alert->id])->assertHasErrors();
        GarimpoServer::actingAs($user)->tool(DeleteAlert::class, ['alert_id' => $alert->id])->assertOk();
        $this->assertSame(0, $user->jobAlerts()->count());

        $application = $user->jobApplications()->create(['title' => 'Dev', 'applied_at' => today()]);
        GarimpoServer::actingAs(User::factory()->create())->tool(DeleteApplication::class, ['application_id' => $application->id])->assertHasErrors();
        GarimpoServer::actingAs($user)->tool(DeleteApplication::class, ['application_id' => $application->id])->assertOk();
        $this->assertSame(0, $user->jobApplications()->count());
    }
}
