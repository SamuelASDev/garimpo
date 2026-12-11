<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\ResumeVariantController;
use App\Models\ResumeVariant;
use App\Services\ResumeTemplate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Cria uma variação do currículo (versão para um foco: uma stack, uma área, uma vaga de fora do Garimpo...) ou atualiza uma existente (variant_id, de list-resumes). Para criar: name e "data" (mesmo formato JSON de save-resume). Para atualizar: envie só o que muda (ex.: só job_description, sem "data", mantém o currículo). job_description guarda o texto inteiro de uma vaga para a IA do site usar como alvo nas sugestões e no chat. O currículo principal não muda. Nunca invente dados e confirme com o usuário antes de salvar.')]
class SaveVariant extends Tool
{
    public function handle(Request $request, ResumeTemplate $template): Response
    {
        $creating = ! $request->get('variant_id');
        $input = $request->validate([
            'variant_id' => ['nullable', 'integer'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:80'],
            'category' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:300'],
            'job_description' => ['nullable', 'string', 'max:'.ResumeVariant::JOB_DESCRIPTION_MAX],
            'data' => [$creating ? 'required' : 'sometimes', 'array'],
            'data.nome' => ['required_with:data', 'string'],
        ]);
        $user = $request->user();

        // Só os campos enviados mudam (texto vazio apaga o campo opcional).
        $details = array_map(fn ($value) => $value === '' ? null : $value, array_intersect_key($input, array_flip(['name', 'category', 'description', 'job_description'])));
        if (isset($input['data'])) {
            // data inteiro da requisição: o validate só devolve as chaves validadas (data.nome).
            $data = $request->get('data');
            $details['html'] = ResumeTemplate::withHeaderFrom($template->render($data, $user->resume_model), $user->resume?->html);
            $details['resume_model'] = $user->resume_model;
        }

        if (! $creating) {
            $variant = $user->resumeVariants()->find($input['variant_id']);
            if (! $variant) {
                return Response::error('Variação não encontrada. Veja as variações em list-resumes.');
            }
            $variant->update($details);

            return Response::text("Variação \"{$variant->name}\" atualizada. O usuário pode revisar em: ".route('variants.edit', $variant));
        }

        if ($user->resumeVariants()->count() >= ResumeVariantController::MAX_PER_USER) {
            return Response::error('O usuário chegou ao limite de '.ResumeVariantController::MAX_PER_USER.' variações. Peça para ele excluir uma (delete-variant) ou atualize uma existente (variant_id).');
        }

        $variant = $user->resumeVariants()->create($details);

        return Response::text("Variação \"{$variant->name}\" criada (variant_id {$variant->id}). O usuário pode revisar em: ".route('variants.edit', $variant));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'variant_id' => $schema->integer()->description('Opcional: ID da variação a atualizar (de list-resumes). Sem ele, cria uma nova.'),
            'name' => $schema->string()->description('Nome da variação, ex.: "Dev Júnior JS/React/Node" (obrigatório ao criar)'),
            'category' => $schema->string()->description('Categoria, ex.: Back-end, Front-end, Full stack, Dados, Suporte, Estágio'),
            'description' => $schema->string()->description('Foco da variação: para que serve e o que destacar (até 300 caracteres)'),
            'job_description' => $schema->string()->description('Opcional: texto inteiro de uma vaga (anúncio) para a variação mirar; texto vazio remove'),
            'data' => $schema->object()->description('Currículo no formato JSON de save-resume (obrigatório ao criar; ao atualizar, só se for trocar o currículo)'),
        ];
    }
}
