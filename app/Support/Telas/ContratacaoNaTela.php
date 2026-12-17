<?php

namespace App\Support\Telas;

use App\Enums\SituacaoDaAtivacao;
use App\Models\Contratacao;
use App\Models\ConversaoDeDemonstracao;
use App\Models\ModuloDoSistema;
use App\Models\Sistema;
use App\Support\Cadastros\Identificador;
use App\Support\Integracao\TelasDoConectus;

/** Uma contratação como a tela da empresa a mostra (sem credenciais nem segredos). */
class ContratacaoNaTela
{
    /** @return array<string, mixed> */
    public static function montar(Contratacao $c): array
    {
        $antes = $c->situacao_da_ativacao->antesDaAtivacao();

        return [
            'id' => $c->id,
            'ligado' => $c->ligado,
            'mudouEm' => $c->mudou_em?->toIso8601String(),
            'identificador' => $c->identificador,
            // A sugestão vem do nome da empresa (só para quem ainda não tem identificador).
            'sugestao' => $c->identificador ?? ($c->eServico() ? null : Identificador::sugerir($c->empresa->nome, $c->sistema_id, $c->id)),
            'demonstracao' => $c->demonstracao,
            'situacao' => $c->situacao_da_ativacao->value,
            'situacaoRotulo' => $c->situacao_da_ativacao->rotulo(),
            'antesDaAtivacao' => $antes,
            'ativadaEm' => $c->ativada_em?->toIso8601String(),
            'enviadaEm' => $c->enviada_em?->toIso8601String(),
            'erroNoEnvio' => $c->erro_no_envio,
            'temCredenciais' => $c->credenciais !== null,
            'modulos' => $c->sistema->modulos->map(fn (ModuloDoSistema $m) => [
                'chave' => $m->chave,
                'nome' => $m->nome,
                'descricao' => $m->descricao,
                'ligado' => $c->moduloLigado($m->chave),
            ])->values()->all(),
            'ativacao' => $c->ultimaAtivacao?->paraATela(),
            'podeTentarDeNovo' => $c->podeTentarDeNovo(),
            // O primeiro administrador salvo (só antes da ativação; depois, a lista vem do sistema).
            'administrador' => $antes ? ['nome' => $c->administrador['nome'] ?? '', 'email' => $c->administrador['email'] ?? ''] : null,
            'endereco' => $c->endereco,
            // Converter em demonstração e tirar da demonstração: o sistema principal que já existe no
            // sistema (ativado ou ligado do jeito antigo); a última rodada (em andamento, parada ou
            // terminada há pouco) com os passos.
            'podeConverter' => $c->dentro_de_id === null && $c->identificador !== null
                && in_array($c->situacao_da_ativacao, [SituacaoDaAtivacao::Ativada, SituacaoDaAtivacao::Antiga], true),
            'conversao' => $c->dentro_de_id === null ? ConversaoDeDemonstracao::query()->where('contratacao_id', $c->id)
                ->where(fn ($q) => $q->whereIn('situacao', ['em_andamento', 'falhou'])->orWhere('terminada_em', '>=', now()->subMinutes(10)))
                ->where('situacao', '!=', 'substituida')->latest('id')->first()?->paraATela() : null,
            // O painel do Conectus desta empresa (as telas que eram do Painel MarkCel), já ligado lá.
            'painel' => TelasDoConectus::eOConectus($c->sistema) && filled($c->identificador)
                && in_array($c->situacao_da_ativacao, [SituacaoDaAtivacao::Ativada, SituacaoDaAtivacao::Antiga], true)
                ? "/empresas/{$c->empresa_id}/sistemas/{$c->id}/painel" : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function sistema(Sistema $s): array
    {
        return [
            'id' => $s->id,
            'nome' => $s->nome,
            'codigo' => $s->codigo,
            'papeis' => $s->papeis(),
            'temApi' => $s->temApi(),
            'pedeAdministrador' => $s->pede_administrador,
            // O sistema tem administradores por empresa (GET estado: caracteristicas.administradores).
            'temAdministradores' => ($s->estado['caracteristicas']['administradores'] ?? false) === true,
        ];
    }
}
