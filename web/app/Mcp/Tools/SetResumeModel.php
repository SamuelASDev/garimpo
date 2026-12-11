<?php

namespace App\Mcp\Tools;

use App\Enums\ResumeModel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Troca o modelo de currículo do usuário: "garimpo" (títulos em azul, cabeçalho centralizado, cargo alvo e soft skills) ou "classico" (preto e branco, serifado, resumo profissional, sem soft skills). Muda o visual do currículo principal e vale para os próximos currículos criados; variações e currículos por vaga que já existem continuam no modelo deles. Confirme com o usuário antes.')]
class SetResumeModel extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['model' => ['required', Rule::enum(ResumeModel::class)]]);
        $model = ResumeModel::from($data['model']);
        $request->user()->forceFill(['resume_model' => $model])->save();

        return Response::text("Modelo de currículo alterado para {$model->label()}. Vale para o principal e para os próximos currículos.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'model' => $schema->string()->enum(array_column(ResumeModel::cases(), 'value'))->description('garimpo ou classico')->required(),
        ];
    }
}
