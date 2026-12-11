<?php

namespace App\Mcp\Tools;

use App\Models\JobAlert;
use App\Services\JobClassifier;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Cria um alerta de vagas (o usuário recebe no máximo 1 e-mail por dia com as vagas novas que batem com os filtros, os mesmos de search-jobs) ou pausa/reativa um existente (alert_id + active). Confirme com o usuário antes de criar.')]
class SaveAlert extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'alert_id' => ['nullable', 'integer'],
            'active' => ['nullable', 'boolean'],
            'name' => ['nullable', 'string', 'max:80'],
            'q' => ['nullable', 'string', 'max:60'],
            'seniority' => ['nullable', 'string'],
            'area' => ['nullable', 'string'],
            'tech' => ['nullable', 'array', 'max:10'],
            'tech.*' => ['string'],
            'remote' => ['nullable', 'boolean'],
            'mode' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:60'],
            'state' => ['nullable', 'string', 'size:2'],
        ]);
        $user = $request->user();

        if ($data['alert_id'] ?? null) {
            $alert = $user->jobAlerts()->find($data['alert_id']);
            if (! $alert) {
                return Response::error('Alerta não encontrado. Veja em list-alerts.');
            }
            $alert->update(['active' => $data['active'] ?? ! $alert->active]);

            return Response::text("Alerta \"{$alert->name}\" ".($alert->active ? 'reativado.' : 'pausado.'));
        }

        if ($user->jobAlerts()->count() >= JobAlert::MAX_PER_USER) {
            return Response::error('O usuário já tem '.JobAlert::MAX_PER_USER.' alertas. Peça para ele apagar um (delete-alert).');
        }

        // Mesma limpeza do site: só filtros conhecidos.
        $alert = new JobAlert(['filters' => JobAlert::cleanFilters($data)]);
        $alert->name = trim((string) ($data['name'] ?? '')) ?: mb_substr($alert->describe(), 0, 80);
        $user->jobAlerts()->save($alert);

        return Response::text("Alerta criado: {$alert->describe()} (alert_id {$alert->id}). O usuário recebe no máximo 1 e-mail por dia.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'alert_id' => $schema->integer()->description('Para pausar ou reativar um alerta existente (de list-alerts)'),
            'active' => $schema->boolean()->description('Com alert_id: true reativa, false pausa'),
            'name' => $schema->string()->description('Nome do alerta (opcional)'),
            'q' => $schema->string()->description('Texto no cargo ou empresa'),
            'seniority' => $schema->string()->enum(JobClassifier::SENIORITIES),
            'area' => $schema->string()->enum(array_keys(JobClassifier::AREAS)),
            'tech' => $schema->array()->items($schema->string())->description('Tecnologias exatas, ex.: ["PHP", "Laravel"]'),
            'remote' => $schema->boolean()->description('Só vagas remotas'),
            'mode' => $schema->string()->enum(array_keys(JobClassifier::WORK_MODES)),
            'city' => $schema->string()->description('Cidade, ex.: São Paulo'),
            'state' => $schema->string()->description('UF com 2 letras, ex.: SP'),
        ];
    }
}
