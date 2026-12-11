<?php

namespace App\Mcp\Tools;

use App\Models\JobPosting;
use App\Models\PastedDescription;
use App\Services\ContactMasker;
use App\Services\JobIngestor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Guarda a descrição completa de uma vaga do Garimpo que veio só com resumo (o usuário cola o texto do anúncio). Vale só para ele: get-job, prepare-tailored-resume e review-resume passam a usar esse texto. Envie remove=true para voltar à descrição do site de origem. Para vagas de fora do Garimpo, use save-variant com job_description.')]
class SaveJobDescription extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'job_id' => ['required', 'integer'],
            'description' => ['required_unless:remove,true', 'nullable', 'string', 'min:200', 'max:30000'],
            'remove' => ['nullable', 'boolean'],
        ], ['description.min' => 'Envie a descrição completa da vaga (pelo menos 200 caracteres).']);

        $job = JobPosting::find($data['job_id']);
        if (! $job) {
            return Response::error('Vaga não encontrada.');
        }
        $where = ['user_id' => $request->user()->id, 'job_posting_id' => $job->id];

        if ($data['remove'] ?? false) {
            PastedDescription::where($where)->delete();

            return Response::text('Voltamos a usar a descrição do site de origem.');
        }

        // Mesma limpeza do site: tira HTML e esconde contatos (e-mail, telefone).
        PastedDescription::updateOrCreate($where, ['description' => ContactMasker::strip(JobIngestor::cleanDescription($data['description']))]);

        return Response::text("Descrição salva para \"{$job->title}\". Gere o currículo da vaga de novo (prepare-tailored-resume) para usar o texto completo.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'job_id' => $schema->integer()->required(),
            'description' => $schema->string()->description('Texto completo do anúncio (mínimo 200 caracteres)'),
            'remove' => $schema->boolean()->description('true para apagar a descrição colada'),
        ];
    }
}
