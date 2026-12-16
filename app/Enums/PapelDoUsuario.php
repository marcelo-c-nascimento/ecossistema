<?php

namespace App\Enums;

/** O papel de quem entra no Ecossistema (a equipe da MarkCel). */
enum PapelDoUsuario: string
{
    case Administrador = 'administrador';
    case Suporte = 'suporte';

    public function rotulo(): string
    {
        return match ($this) {
            self::Administrador => 'Administrador',
            self::Suporte => 'Suporte',
        };
    }

    public function descricao(): string
    {
        return match ($this) {
            self::Administrador => 'Faz tudo: cadastros, configurações e usuários.',
            self::Suporte => 'Atende os chamados e consulta os cadastros, sem alterar.',
        };
    }
}
