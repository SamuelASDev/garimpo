<?php

namespace App\Mcp\Tools;

use App\Models\JobAlert;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Lista os alertas de vagas do usuário (e-mail diário com as vagas novas que batem com os filtros): alert_id, nome, filtros, se está ativo e quando foi o último envio.')]
class ListAlerts extends Tool
{
    public function handle(Request $request): Response
    {
        return Response::json($request->user()->jobAlerts()->latest()->get()->map(fn (JobAlert $alert): array => [
            'alert_id' => $alert->id,
            'nome' => $alert->name,
            'filtros' => $alert->describe(),
            'ativo' => $alert->active,
            'ultimo_envio' => $alert->last_sent_at?->toDateTimeString(),
        ]));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
