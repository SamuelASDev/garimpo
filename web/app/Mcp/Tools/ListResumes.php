<?php

namespace App\Mcp\Tools;

use App\Models\ResumeTailoring;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Lista os currículos do usuário: o principal, os adaptados para vagas (job_id) e as variações que ele criou para um foco, como uma stack ou área (variant_id), com o modelo de cada um (garimpo ou classico). Use get-resume com job_id ou variant_id para ler um deles.')]
class ListResumes extends Tool
{
    public function handle(Request $request): Response
    {
        $user = $request->user();

        return Response::json([
            'modelo_escolhido' => $user->resume_model->value, // vale para o principal e para os próximos (set-resume-model troca)
            'principal' => $user->resume ? ['modelo' => $user->resume_model->value, 'atualizado_em' => $user->resume->updated_at->toDateTimeString()] : null,
            'por_vaga' => ResumeTailoring::with('jobPosting:id,title,company')->where('user_id', $user->id)->latest('updated_at')->get()
                ->filter(fn ($t) => $t->jobPosting)
                ->map(fn ($t) => ['job_id' => $t->job_posting_id, 'vaga' => $t->jobPosting->title, 'empresa' => $t->jobPosting->company, 'modelo' => $t->resume_model->value, 'atualizado_em' => $t->updated_at->toDateTimeString()])
                ->values(),
            'variacoes' => $user->resumeVariants()->latest('updated_at')->get()
                ->map(fn ($v) => ['variant_id' => $v->id, 'nome' => $v->name, 'categoria' => $v->category, 'descricao' => $v->description, 'tem_vaga_colada' => filled($v->job_description), 'modelo' => $v->resume_model->value, 'atualizado_em' => $v->updated_at->toDateTimeString()])
                ->values(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
