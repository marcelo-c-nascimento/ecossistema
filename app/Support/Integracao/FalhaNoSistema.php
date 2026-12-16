<?php

namespace App\Support\Integracao;

use RuntimeException;

/** O sistema não respondeu, recusou ou respondeu fora do esperado. A mensagem vai para a tela. */
class FalhaNoSistema extends RuntimeException
{
    public function __construct(string $mensagem, public readonly ?int $status = null)
    {
        parent::__construct($mensagem);
    }
}
