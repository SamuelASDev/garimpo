<?php

namespace App\Mcp\Tools;

use App\Models\ResumeTailoring;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Exclui o currículo adaptado de uma vaga (job_id, de list-resumes). Não tem como desfazer: só use depois que o usuário confirmar. O currículo principal não muda.')]
class DeleteTailoredResume extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['job_id' => ['required', 'integer']]);
        $deleted = ResumeTailoring::where('user_id', $request->user()->id)->where('job_posting_id', $data['job_id'])->delete();

        return $deleted
            ? Response::text('Currículo da vaga excluído.')
            : Response::error('Não há currículo adaptado para essa vaga. Veja em list-resumes.');
    }

    public function schema(JsonSchema $schema): array
    {
        return ['job_id' => $schema->integer()->required()];
    }
}
