<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Apaga um alerta de vagas (alert_id, de list-alerts). Só use depois que o usuário confirmar; para parar por um tempo, prefira save-alert com active=false.')]
class DeleteAlert extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['alert_id' => ['required', 'integer']]);
        $alert = $request->user()->jobAlerts()->find($data['alert_id']);
        if (! $alert) {
            return Response::error('Alerta não encontrado. Veja em list-alerts.');
        }
        $alert->delete();

        return Response::text("Alerta \"{$alert->name}\" apagado.");
    }

    public function schema(JsonSchema $schema): array
    {
        return ['alert_id' => $schema->integer()->required()];
    }
}
