<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Remove uma candidatura do controle (application_id, de list-applications). Só use depois que o usuário confirmar; para registrar que não deu certo, prefira update-application com status.')]
class DeleteApplication extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['application_id' => ['required', 'integer']]);
        $application = $request->user()->jobApplications()->find($data['application_id']);
        if (! $application) {
            return Response::error('Candidatura não encontrada.');
        }
        $application->delete();

        return Response::text("Candidatura #{$application->id} removida.");
    }

    public function schema(JsonSchema $schema): array
    {
        return ['application_id' => $schema->integer()->required()];
    }
}
