<?php

namespace App\Jobs;

use App\Models\Exclusao;
use App\Support\Integracao\Exclusor;
use App\Support\Registros\Registros;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Roda os passos de uma exclusão na fila (um processo à parte), como a ativação: a resposta volta
 * na hora e a tela acompanha cada passo.
 */
class ExecutarExclusao implements ShouldQueue
{
    use Queueable;

    /** Uma tentativa só: o "Tentar de novo" é da tela. */
    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $exclusaoId) {}

    public function handle(Exclusor $exclusor): void
    {
        $exclusao = Exclusao::query()->find($this->exclusaoId);

        if ($exclusao !== null && $exclusao->situacao === 'em_andamento') {
            set_time_limit(0);

            $exclusor->executar($exclusao);
        }
    }

    /** O processo da fila caiu ou passou do tempo: a exclusão fica como falha (dá para tentar de novo). */
    public function failed(?Throwable $erro): void
    {
        $exclusao = Exclusao::query()->find($this->exclusaoId);

        if ($exclusao === null || $exclusao->situacao !== 'em_andamento') {
            return;
        }

        $exclusao->update(['situacao' => 'falhou', 'terminada_em' => now()]);
        Registros::registrar('exclusao.falhou', 'A exclusão parou no meio (o processo da fila não terminou): tente de novo.', $exclusao->empresa, ['exclusao' => $exclusao->id]);
    }
}
