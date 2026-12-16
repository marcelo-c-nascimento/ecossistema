<?php

namespace App\Enums;

enum SituacaoDaEmpresa: string
{
    case Ativa = 'ativa';
    case Suspensa = 'suspensa';

    public function rotulo(): string
    {
        return match ($this) {
            self::Ativa => 'Ativa',
            self::Suspensa => 'Suspensa',
        };
    }
}
