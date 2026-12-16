<?php

namespace App\Enums;

/** A situação de cada passo de uma ativação. */
enum SituacaoDoPasso: string
{
    case Pendente = 'pendente';
    case EmAndamento = 'em_andamento';
    case Feito = 'feito';
    case Falhou = 'falhou';
    case Desfeito = 'desfeito';

    public function rotulo(): string
    {
        return match ($this) {
            self::Pendente => 'Pendente',
            self::EmAndamento => 'Em andamento',
            self::Feito => 'Feito',
            self::Falhou => 'Falhou',
            self::Desfeito => 'Desfeito',
        };
    }
}
