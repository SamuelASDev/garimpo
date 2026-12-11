<?php

namespace Tests\Feature;

use App\Enums\ResumeModel;
use App\Mcp\Servers\GarimpoServer;
use App\Mcp\Tools\SaveVariant;
use App\Models\JobPosting;
use App\Models\User;
use App\Services\AiWriter;
use App\Services\ResumeTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResumeModelTest extends TestCase
{
    use RefreshDatabase;

    private const DATA = [
        'nome' => 'Fulano de Tal',
        'contato' => 'Corumbá - MS | (67) 99999-0000 | fulano@email.com',
        'links' => 'github.com/fulano',
        'objetivo' => ['cargo' => 'Desenvolvedor Júnior', 'texto' => 'Formado em ADS, busco uma vaga como Desenvolvedor Júnior.'],
        'formacao' => [['curso' => 'Análise e Desenvolvimento de Sistemas', 'instituicao' => 'IFMS', 'periodo' => '07/2022 – 07/2025']],
        'experiencias' => [['cargo' => 'Estagiário', 'empresa' => 'LIADS', 'periodo' => 'Jan/2025 – Out/2025', 'atividades' => ['Desenvolvi CRUDs em Laravel.']]],
        'projetos' => [['nome' => 'Garimpo', 'periodo' => 'Nov/2026', 'descricao' => 'Agregador de vagas de TI.']],
        'cursos' => ['Escola da Nuvem – AWS re/Start – 300h'],
        'habilidades_tecnicas' => ['PHP', 'Laravel'],
        'idiomas' => ['Português – Nativo'],
    ];

    public function test_user_chooses_the_model_and_starts_from_its_blank_template(): void
    {
        $user = User::factory()->create();
        $this->assertSame(ResumeModel::Garimpo, $user->fresh()->resume_model);
        $this->actingAs($user)->get(route('resume.edit'))->assertSee('Objetivo')->assertDontSee('resume-classico');

        $this->actingAs($user)->patch(route('resumes.model'), ['resume_model' => 'classico'])->assertRedirect();
        $this->actingAs($user)->patch(route('resumes.model'), ['resume_model' => 'inventado'])->assertSessionHasErrors('resume_model');

        $this->assertSame(ResumeModel::Classico, $user->fresh()->resume_model);
        $this->actingAs($user)->get(route('resume.edit'))->assertOk()
            ->assertSee('Seu Nome Completo')->assertSee('Resumo profissional')->assertSee('Competências técnicas')->assertSee('resume-classico');
    }

    public function test_switching_the_model_changes_only_the_main_resume_and_new_documents(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['resume_model' => 'classico'])->save();
        $this->actingAs($user)->post(route('variants.store'), ['name' => 'Feita no clássico', 'base' => 'modelo']);
        $classic = $user->resumeVariants()->sole();

        $this->actingAs($user)->patch(route('resumes.model'), ['resume_model' => 'garimpo']);
        $this->actingAs($user)->post(route('variants.store'), ['name' => 'Feita no Garimpo', 'base' => 'modelo']);

        $this->assertSame([ResumeModel::Classico, ResumeModel::Garimpo], $user->resumeVariants()->orderBy('id')->pluck('resume_model')->all());
        $this->actingAs($user)->get(route('variants.edit', $classic))->assertSee('resume-classico');
        $this->actingAs($user)->get(route('resume.edit'))->assertDontSee('resume-classico');

        // O PDF sai no modelo do documento que o editor manda, não no da conta.
        $this->assertStringContainsString('Times', view('exports.pdf', ['html' => '<p>x</p>', 'model' => ResumeModel::Classico])->render());
        $this->actingAs($user)->post(route('export.pdf'), ['html' => $classic->html, 'model' => 'classico'])->assertOk();
        $this->actingAs($user)->post(route('export.pdf'), ['html' => $classic->html, 'model' => 'inventado'])->assertOk();
    }

    public function test_classic_model_lays_out_the_same_data_like_the_recruiter_template(): void
    {
        $html = (new ResumeTemplate)->render(self::DATA, ResumeModel::Classico);

        $this->assertStringStartsWith('<h1>Fulano de Tal</h1>', $html);
        $this->assertStringContainsString('<p>Corumbá - MS | (67) 99999-0000 | fulano@email.com | github.com/fulano</p>', $html);
        $this->assertStringContainsString('<h2>Resumo profissional</h2><p>Formado em ADS', $html);
        $this->assertStringContainsString('<p>Análise e Desenvolvimento de Sistemas – IFMS | 07/2022 – 07/2025</p>', $html);
        $this->assertStringContainsString('<h2>Competências técnicas</h2><p>PHP | Laravel</p>', $html);
        $this->assertStringContainsString('<p>LIADS – Estagiário | Jan/2025 – Out/2025</p><ul><li><p>Desenvolvi CRUDs em Laravel.</p></li></ul>', $html);
        $this->assertStringContainsString('<p>Garimpo | Nov/2026</p><ul><li><p>Agregador de vagas de TI.</p></li></ul>', $html);
        $this->assertStringContainsString('<h2>Licenças e certificados</h2>', $html);
        $this->assertStringNotContainsString('Cargo alvo', $html);
        $this->assertStringContainsString('<p>PHP | <mark>ADICIONE: Linux</mark></p>', (new ResumeTemplate)->render(['habilidades_tecnicas' => ['PHP', '[[ADICIONE: Linux]']], ResumeModel::Classico)); // aviso mal fechado pela IA
        $this->assertStringNotContainsString('Responsabilidade', (new ResumeTemplate)->render(ResumeTemplate::EXAMPLE, ResumeModel::Classico)); // sem soft skills
        $this->assertStringNotContainsString('text-align', $html);

        // Cabeçalho real vem do principal, mas no alinhamento do modelo (à esquerda).
        $main = (new ResumeTemplate)->render(self::DATA);
        $this->assertStringContainsString('text-align: center', $main);
        $this->assertStringNotContainsString('text-align', ResumeTemplate::withHeaderFrom($html, $main));
    }

    public function test_tailoring_prompt_follows_the_model_and_spreads_missing_items(): void
    {
        $user = User::factory()->create();
        $resume = $user->resume()->create(['html' => (new ResumeTemplate)->render(self::DATA, ResumeModel::Classico)]);
        $job = JobPosting::create(['source' => 'gupy', 'url' => 'https://x.test/1', 'fingerprint' => 'a', 'title' => 'SRE Júnior', 'description' => 'Linux e inglês']);
        $match = ['missing' => ['Linux'], 'soft_missing' => []];
        $writer = app(AiWriter::class);

        $garimpo = $writer->prompt($resume, $job, $match);
        $this->assertStringNotContainsString('modelo CLÁSSICO', $garimpo);
        $this->assertStringContainsString('na experiência ou no projeto', $garimpo);

        $user->forceFill(['resume_model' => 'classico'])->save();
        $classic = $writer->prompt($resume->fresh(), $job, $match);
        $this->assertStringContainsString('RESUMO PROFISSIONAL', $classic);
        $this->assertStringContainsString('em "idiomas"', $classic);
        $this->assertStringNotContainsString('Competências comportamentais', $classic); // clássico não tem soft skills
        $this->assertStringContainsString('Competências comportamentais', $garimpo);
        $this->assertStringContainsString('(troque se não for da área da vaga): Desenvolvedor Júnior', $classic); // cargo lido do resumo
    }

    public function test_connected_ai_and_exports_follow_the_chosen_model(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['resume_model' => 'classico'])->save();

        GarimpoServer::actingAs($user)->tool(SaveVariant::class, ['name' => 'Cloud', 'data' => self::DATA])->assertOk();
        $this->assertStringContainsString('<h2>Experiências profissionais</h2>', $user->resumeVariants()->sole()->html);

        $html = $user->resumeVariants()->sole()->html;
        $this->actingAs($user)->post(route('export.pdf'), ['html' => $html])->assertOk()->assertDownload('curriculo.pdf');
        $this->actingAs($user)->post(route('export.word'), ['html' => $html])->assertOk()->assertDownload('curriculo.docx');
        $this->assertStringContainsString('Times', view('exports.pdf', ['html' => $html, 'model' => ResumeModel::Classico])->render());
    }
}
