<?php

namespace App\Jobs;

use App\Enums\SituacaoDaAtivacao;
use App\Models\Ativacao;
use App\Support\Integracao\Ativador;
use App\Support\Registros\Registros;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Roda os passos de uma ativação na fila (um processo à parte): a resposta volta na hora e a tela
 * acompanha cada passo pela atualização leve, enquanto o processo da fila marca um a um.
 */
class ExecutarAtivacao implements ShouldQueue
{
    use Queueable;

    /** Uma tentativa só: o "Tentar de novo" é da tela (com o desfazer de cada passo). */
    public int $tries = 1;

    /** A espera da criação pode passar dos 60 s comuns da fila. */
    public int $timeout = 900;

    public function __construct(public readonly int $ativacaoId) {}

    public function handle(Ativador $ativador): void
    {
        $ativacao = Ativacao::query()->find($this->ativacaoId);

        if ($ativacao !== null && $ativacao->situacao === 'em_andamento') {
            set_time_limit(0);

            $ativador->executar($ativacao);
        }
    }

    /** O processo da fila caiu ou passou do tempo: a ativação fica como falha (dá para tentar de novo). */
    public function failed(?Throwable $erro): void
    {
        $ativacao = Ativacao::query()->with('contratacao')->find($this->ativacaoId);

        if ($ativacao === null || $ativacao->situacao !== 'em_andamento') {
            return;
        }

        $ativacao->update(['situacao' => 'falhou', 'terminada_em' => now()]);
        $ativacao->contratacao->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Falhou]);
        Registros::registrar('ativacao.falhou', 'A ativação parou no meio (o processo da fila não terminou): tente de novo.', $ativacao->contratacao->empresa, ['contratacao' => $ativacao->contratacao_id, 'ativacao' => $ativacao->id]);
    }
}
