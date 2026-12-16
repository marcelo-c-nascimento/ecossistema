<?php

namespace App\Enums;

/** Em que pé está a ligação de uma contratação dentro do sistema de verdade. */
enum SituacaoDaAtivacao: string
{
    /** Só registrada no Ecossistema: o sistema ainda não sabe. */
    case NaoAtivada = 'nao_ativada';
    /** Já existia no sistema, ligada à mão (antes do Ecossistema): até ser ativada aqui. */
    case Antiga = 'antiga';
    case EmAndamento = 'em_andamento';
    case Ativada = 'ativada';
    case Falhou = 'falhou';

    public function rotulo(): string
    {
        return match ($this) {
            self::NaoAtivada => 'Não ativada',
            self::Antiga => 'Ligada do jeito antigo',
            self::EmAndamento => 'Ativando',
            self::Ativada => 'Ativada',
            self::Falhou => 'A ativação falhou',
        };
    }

    /** Antes da ativação, o identificador e a demonstração ainda podem mudar. */
    public function antesDaAtivacao(): bool
    {
        return in_array($this, [self::NaoAtivada, self::Antiga, self::Falhou], true);
    }
}
