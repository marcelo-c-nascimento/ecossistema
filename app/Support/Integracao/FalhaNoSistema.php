<?php

namespace App\Support\Integracao;

use RuntimeException;

/** O sistema não respondeu, recusou ou respondeu fora do esperado. A mensagem vai para a tela. */
class FalhaNoSistema extends RuntimeException
{
    /**
     * @param  array<string, list<string>|string>  $erros  campo a campo, quando o sistema recusou os dados (422)
     */
    public function __construct(string $mensagem, public readonly ?int $status = null, public readonly array $erros = [])
    {
        parent::__construct($mensagem);
    }
}
