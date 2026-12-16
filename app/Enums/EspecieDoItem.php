<?php

namespace App\Enums;

/** As espécies de item configurável que um sistema, subsistema ou serviço pode declarar. */
enum EspecieDoItem: string
{
    /** Uma palavra com singular e plural (ex.: como chamar quem é atendido). */
    case Termo = 'termo';
    /** Um texto livre, de uma ou várias linhas. */
    case Texto = 'texto';
    /** Uma lista de textos curtos, um por linha. */
    case Lista = 'lista';
    /** Ligado ou desligado. */
    case LigaDesliga = 'liga_desliga';

    public function rotulo(): string
    {
        return match ($this) {
            self::Termo => 'Termo (singular e plural)',
            self::Texto => 'Texto',
            self::Lista => 'Lista',
            self::LigaDesliga => 'Liga/desliga',
        };
    }
}
