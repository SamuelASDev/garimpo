<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Exclui uma variação do currículo (variant_id, de list-resumes). Não tem como desfazer: só use depois que o usuário confirmar explicitamente qual variação apagar. O currículo principal não muda.')]
class DeleteVariant extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['variant_id' => ['required', 'integer']]);
        $variant = $request->user()->resumeVariants()->find($data['variant_id']);
        if (! $variant) {
            return Response::error('Variação não encontrada. Veja as variações em list-resumes.');
        }
        $variant->delete();

        return Response::text("Variação \"{$variant->name}\" excluída.");
    }

    public function schema(JsonSchema $schema): array
    {
        return ['variant_id' => $schema->integer()->required()];
    }
}
