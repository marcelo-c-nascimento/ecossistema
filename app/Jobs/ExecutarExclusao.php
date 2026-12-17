<?php

namespace App\Jobs;

use App\Models\Exclusao;
use App\Support\Integracao\Exclusor;
use Illuminate\Foundation\Bus\Dispatchable;

/** Roda os passos de uma exclusão depois da resposta (a tela acompanha os passos). */
class ExecutarExclusao
{
    use Dispatchable;

    public function __construct(public readonly int $exclusaoId) {}

    public function handle(Exclusor $exclusor): void
    {
        $exclusao = Exclusao::query()->find($this->exclusaoId);

        if ($exclusao !== null && $exclusao->situacao === 'em_andamento') {
            set_time_limit(0);

            $exclusor->executar($exclusao);
        }
    }
}
