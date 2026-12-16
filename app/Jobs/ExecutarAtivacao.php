<?php

namespace App\Jobs;

use App\Models\Ativacao;
use App\Support\Integracao\Ativador;
use Illuminate\Foundation\Bus\Dispatchable;

/** Roda os passos de uma ativação depois da resposta (a tela acompanha pela atualização leve). */
class ExecutarAtivacao
{
    use Dispatchable;

    public function __construct(public readonly int $ativacaoId) {}

    public function handle(Ativador $ativador): void
    {
        $ativacao = Ativacao::query()->find($this->ativacaoId);

        if ($ativacao !== null && $ativacao->situacao === 'em_andamento') {
            // Depois da resposta, a espera da criação pode passar do limite comum do PHP.
            set_time_limit(0);

            $ativador->executar($ativacao);
        }
    }
}
