<?php

namespace App\Enums;

/** Modelos de currículo: os mesmos dados, montagem e visual diferentes. */
enum ResumeModel: string
{
    case Garimpo = 'garimpo';
    case Classico = 'classico';

    public function label(): string
    {
        return match ($this) {
            self::Garimpo => 'Garimpo',
            self::Classico => 'Clássico',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Garimpo => 'Títulos em azul, cabeçalho centralizado, objetivo com cargo alvo e soft skills',
            self::Classico => 'Preto e branco, fonte serifada, tudo alinhado à esquerda, direto ao ponto',
        };
    }
}
