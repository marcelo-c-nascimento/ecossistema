<?php

namespace App\Jobs;

use App\Models\ConversaoDeDemonstracao;
use App\Support\Integracao\Conversor;
use App\Support\Registros\Registros;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Roda os passos de uma conversão em demonstração (ou da volta) na fila, como a exclusão: a
 * resposta volta na hora e a tela acompanha cada passo.
 */
class ExecutarConversao implements ShouldQueue
{
    use Queueable;

    /** Uma tentativa só: o "Tentar de novo" é da tela. */
    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $conversaoId) {}

    public function handle(Conversor $conversor): void
    {
        $conversao = ConversaoDeDemonstracao::query()->find($this->conversaoId);

        if ($conversao !== null && $conversao->situacao === 'em_andamento') {
            set_time_limit(0);

            $conversor->executar($conversao);
        }
    }

    /** O processo da fila caiu ou passou do tempo: a conversão fica como falha (dá para tentar de novo). */
    public function failed(?Throwable $erro): void
    {
        $conversao = ConversaoDeDemonstracao::query()->find($this->conversaoId);

        if ($conversao === null || $conversao->situacao !== 'em_andamento') {
            return;
        }

        $conversao->update(['situacao' => 'falhou', 'terminada_em' => now()]);
        Registros::registrar('demonstracao.falhou', 'A conversão parou no meio (o processo da fila não terminou): tente de novo.', $conversao->empresa, ['conversao' => $conversao->id]);
    }
}
