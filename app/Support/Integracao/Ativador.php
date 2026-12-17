<?php

namespace App\Support\Integracao;

use App\Enums\SituacaoDaAtivacao;
use App\Enums\SituacaoDoPasso;
use App\Models\Ativacao;
use App\Models\Contratacao;
use App\Models\Sistema;
use App\Models\Usuario;
use App\Support\Registros\Registros;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * A ativação em um passo: ligar um sistema, subsistema ou serviço numa empresa faz tudo sozinho,
 * passo a passo, com a situação de cada um. Se um passo falha, desfaz na ordem inversa o que já
 * foi feito nesta ativação (os DELETEs do contrato) e marca esses passos como desfeitos.
 *
 * - Sistema principal: cria ou adota a empresa no sistema; espera a criação (o Encorpus prepara
 *   a clínica em segundo plano); confere.
 * - Subsistema (ex.: o Conectus dentro do Encorpus): cria ou adota a empresa no subsistema; liga
 *   ao hospedeiro e gera as credenciais (guardadas cifradas na contratação); grava a conexão no
 *   hospedeiro; testa; sincroniza.
 * - Serviço: manda ao hospedeiro o mapa de serviços atualizado.
 */
class Ativador
{
    /**
     * Os passos de uma contratação (todos pendentes).
     *
     * @return list<array{chave: string, nome: string, situacao: string, mensagem: null, em: null}>
     */
    public static function passos(Contratacao $contratacao): array
    {
        $nome = $contratacao->sistema->nome;
        $hospedeiro = $contratacao->dentroDe?->sistema->nome;

        $passos = match (true) {
            $contratacao->eServico() => [
                'servico' => "Ligar {$nome} em {$hospedeiro}",
            ],
            $contratacao->eSubsistema() => [
                'empresa' => "Criar ou adotar a empresa em {$nome}",
                'ligacao' => "Ligar {$nome} a {$hospedeiro} e gerar as credenciais",
                'conexao' => "Gravar a conexão de {$nome} em {$hospedeiro}",
                'teste' => 'Testar a conexão',
                'sincronizar' => 'Sincronizar',
            ],
            default => [
                'empresa' => "Criar ou adotar a empresa em {$nome}",
                'espera' => "Esperar {$nome} preparar a empresa",
                'teste' => "Conferir a empresa em {$nome}",
            ],
        };

        $lista = [];

        foreach ($passos as $chave => $rotulo) {
            $lista[] = ['chave' => $chave, 'nome' => $rotulo, 'situacao' => SituacaoDoPasso::Pendente->value, 'mensagem' => null, 'em' => null];
        }

        return $lista;
    }

    /**
     * Cria a rodada de ativação (os passos pendentes) e marca a contratação como "ativando". A
     * execução é depois da resposta (ExecutarAtivacao).
     *
     * @param  array<string, mixed>  $dados
     */
    public static function preparar(Contratacao $contratacao, array $dados, ?Usuario $usuario): Ativacao
    {
        // Dentro de um sistema, só com ele ativado: senão o pedido ao hospedeiro criaria a empresa
        // lá sem o primeiro administrador (a tela já confere; isto vale por qualquer caminho).
        $hospedeiro = $contratacao->dentroDe;

        if ($hospedeiro !== null && ! $hospedeiro->ativada()) {
            throw new FalhaNoSistema("Ative {$hospedeiro->sistema->nome} primeiro.");
        }

        $contratacao->update(['situacao_da_ativacao' => SituacaoDaAtivacao::EmAndamento]);

        return Ativacao::query()->create([
            'contratacao_id' => $contratacao->id,
            'usuario_id' => $usuario?->id,
            'situacao' => 'em_andamento',
            'passos' => self::passos($contratacao),
            'dados' => $dados,
        ]);
    }

    public function executar(Ativacao $ativacao): void
    {
        $ativacao->loadMissing(['contratacao.sistema.modulos', 'contratacao.empresa', 'contratacao.dentroDe.sistema', 'usuario']);
        $contratacao = $ativacao->contratacao;
        $autor = $ativacao->usuario;
        $descricao = $this->descricao($contratacao);
        $feitos = [];

        Registros::registrar('ativacao.iniciada', "Começou a ativar {$descricao}.", $contratacao->empresa, ['contratacao' => $contratacao->id, 'ativacao' => $ativacao->id], $autor);

        foreach ($ativacao->passos as $passo) {
            $chave = $passo['chave'];
            $ativacao->marcarPasso($chave, SituacaoDoPasso::EmAndamento);

            try {
                $mensagem = $this->passo($chave, $ativacao);
            } catch (Throwable $e) {
                $mensagem = $e instanceof FalhaNoSistema ? $e->getMessage() : 'Erro inesperado: '.class_basename($e).'.';

                if (! $e instanceof FalhaNoSistema) {
                    report($e);
                }

                $ativacao->marcarPasso($chave, SituacaoDoPasso::Falhou, $mensagem);
                Registros::registrar('ativacao.passo_falhou', "Ativação de {$descricao}: falhou o passo \"{$passo['nome']}\": {$mensagem}", $contratacao->empresa, ['contratacao' => $contratacao->id, 'ativacao' => $ativacao->id, 'passo' => $chave], $autor);
                $this->desfazer($ativacao, array_reverse($feitos), $descricao);

                $ativacao->update(['situacao' => 'falhou', 'terminada_em' => now()]);
                $contratacao->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Falhou]);
                Registros::registrar('ativacao.falhou', "A ativação de {$descricao} falhou e o que foi feito nela foi desfeito.", $contratacao->empresa, ['contratacao' => $contratacao->id, 'ativacao' => $ativacao->id], $autor);

                return;
            }

            $feitos[] = $passo;
            $ativacao->marcarPasso($chave, SituacaoDoPasso::Feito, $mensagem);
            Registros::registrar('ativacao.passo_feito', "Ativação de {$descricao}: {$passo['nome']}. {$mensagem}", $contratacao->empresa, ['contratacao' => $contratacao->id, 'ativacao' => $ativacao->id, 'passo' => $chave], $autor);
        }

        $ativacao->update(['situacao' => 'feita', 'terminada_em' => now()]);
        $contratacao->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Ativada, 'ativada_em' => now(), 'enviada_em' => now(), 'erro_no_envio' => null]);

        // Os serviços ligados dentro do sistema foram no mapa de serviços: também estão ativados.
        if ($contratacao->dentro_de_id === null) {
            Contratacao::query()->where('dentro_de_id', $contratacao->id)->where('ligado', true)
                ->whereHas('sistema', fn ($q) => $q->where('e_subsistema', false))
                ->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Ativada->value, 'ativada_em' => now(), 'enviada_em' => now()]);
        }
        Registros::registrar('ativacao.feita', "Ativou {$descricao}.", $contratacao->empresa, ['contratacao' => $contratacao->id, 'ativacao' => $ativacao->id], $autor);
    }

    private function descricao(Contratacao $contratacao): string
    {
        $empresa = $contratacao->empresa->nome;

        return $contratacao->dentroDe
            ? "{$contratacao->sistema->nome} em {$contratacao->dentroDe->sistema->nome} de {$empresa}"
            : "{$contratacao->sistema->nome} de {$empresa}";
    }

    /**
     * A empresa no sistema depois de um pedido de criação sem resposta: devolve a empresa se ela
     * existe em criação ou ativa, senão null (aí o passo falha com a mensagem do silêncio).
     *
     * @return array<string, mixed>|null
     */
    private function consultarDepoisDoSilencio(Sistema $sistema, string $identificador): ?array
    {
        try {
            $empresa = ClienteDoSistema::para($sistema)->get('empresas/'.$identificador);
        } catch (FalhaNoSistema) {
            return null;
        }

        return in_array($empresa['situacao'] ?? null, ['em_criacao', 'ativa'], true) ? $empresa : null;
    }

    /** Faz um passo e devolve a mensagem para a tela. */
    private function passo(string $chave, Ativacao $ativacao): string
    {
        $c = $ativacao->contratacao;
        $sistema = $c->sistema;
        $hospedeiro = $c->dentroDe;

        if ($chave === 'servico') {
            $hospedeiro ?? throw new FalhaNoSistema('Serviço sem o sistema onde roda.');
            ClienteDoSistema::para($hospedeiro->sistema)->put('empresas/'.$hospedeiro->identificador, Provisionamento::corpoDaEmpresa($hospedeiro));
            $subsistemas = Provisionamento::servicosAosSubsistemas($hospedeiro);

            return "{$hospedeiro->sistema->nome} recebeu o mapa de serviços".($subsistemas !== [] ? ' (e também '.implode(', ', $subsistemas).', que atende o serviço dentro dele).' : '.');
        }

        if ($chave === 'empresa') {
            $administrador = $sistema->pede_administrador && $c->situacao_da_ativacao !== SituacaoDaAtivacao::Antiga && $c->dentro_de_id === null
                ? ($ativacao->dados['administrador'] ?? null)
                : null;
            try {
                $resposta = ClienteDoSistema::para($sistema)->put('empresas/'.$c->identificador, Provisionamento::corpoDaEmpresa($c, is_array($administrador) ? $administrador : null));
            } catch (FalhaNoSistema $e) {
                // Sem resposta (status nulo): o sistema pode ter recebido e seguido preparando.
                // Pergunta antes de dar como falha; a empresa em criação ou ativa segue.
                $resposta = $e->status === null ? $this->consultarDepoisDoSilencio($sistema, (string) $c->identificador) : null;

                if ($resposta === null) {
                    throw $e;
                }
            }

            $ativacao->update(['dados' => [...$ativacao->dados, 'situacao_no_sistema' => $resposta['situacao'] ?? null]]);
            $gerida = ($resposta['gerida_pelo_ecossistema'] ?? null) === true ? ' Gerida pelo Ecossistema.' : '';

            return match ($resposta['situacao'] ?? null) {
                'em_criacao' => "{$sistema->nome} começou a preparar a empresa.",
                default => "Empresa {$c->identificador} pronta em {$sistema->nome}.{$gerida}",
            };
        }

        if ($chave === 'espera') {
            return $this->esperar($ativacao);
        }

        if ($chave === 'teste' && $c->dentro_de_id === null) {
            $empresa = ClienteDoSistema::para($sistema)->get('empresas/'.$c->identificador);
            $situacao = $empresa['situacao'] ?? null;

            if (! in_array($situacao, ['ativa', 'suspensa'], true)) {
                throw new FalhaNoSistema("{$sistema->nome} devolveu a empresa na situação \"".(is_string($situacao) ? $situacao : '?').'".');
            }

            $c->update(['endereco' => Provisionamento::enderecoDaResposta($empresa) ?? $c->endereco]);

            return "{$sistema->nome} confirmou a empresa ({$situacao}).";
        }

        $hospedeiro ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');

        return match ($chave) {
            'ligacao' => $this->ligar($c),
            'conexao' => $this->gravarConexao($c),
            'teste' => $this->testar($c),
            'sincronizar' => $this->sincronizar($c),
            default => throw new FalhaNoSistema("Passo desconhecido: {$chave}."),
        };
    }

    /** Consulta o sistema até a empresa ficar pronta (ou falhar), com limite de tempo. */
    private function esperar(Ativacao $ativacao): string
    {
        $c = $ativacao->contratacao;

        if (($ativacao->dados['situacao_no_sistema'] ?? null) !== 'em_criacao') {
            return 'Não precisou esperar.';
        }

        $cliente = ClienteDoSistema::para($c->sistema);
        $limite = now()->addSeconds((int) config('services.ecossistema.espera_da_criacao', 180));
        $intervalo = max(1, (int) config('services.ecossistema.intervalo_da_espera', 3));

        do {
            Sleep::for($intervalo)->seconds();
            $empresa = $cliente->get('empresas/'.$c->identificador);
            $situacao = $empresa['situacao'] ?? null;

            if ($situacao === 'falhou') {
                $erro = is_string($empresa['erro'] ?? null) ? $empresa['erro'] : 'sem detalhe';

                throw new FalhaNoSistema("{$c->sistema->nome} não conseguiu preparar a empresa: {$erro}");
            }

            if ($situacao === 'ativa' || $situacao === 'suspensa') {
                return "{$c->sistema->nome} terminou de preparar a empresa.";
            }
        } while (now()->lt($limite));

        throw new FalhaNoSistema("{$c->sistema->nome} não terminou de preparar a empresa no tempo esperado. Tente de novo daqui a pouco.");
    }

    private function ligar(Contratacao $c): string
    {
        $hospedeiro = $c->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');
        $principal = Provisionamento::enderecoPrincipal($hospedeiro->sistema, (string) $hospedeiro->identificador);

        $resposta = ClienteDoSistema::para($c->sistema)->put("empresas/{$c->identificador}/ligacoes/{$hospedeiro->sistema->codigo}", [
            'identificador_externo' => $hospedeiro->identificador,
            'ativa' => true,
            'principal' => true,
            'enderecos' => [
                'avisos' => "{$principal}/{$c->sistema->codigo}/avisos",
                'dominios' => [$principal],
            ],
            'unidade_padrao' => 'principal',
            'gerar_credenciais' => true,
        ]);

        $token = $resposta['credenciais']['token'] ?? null;
        $segredo = $resposta['credenciais']['segredo_dos_avisos'] ?? null;

        if (! is_string($token) || $token === '' || ! is_string($segredo) || $segredo === '') {
            throw new FalhaNoSistema("{$c->sistema->nome} ligou, mas não devolveu as credenciais.");
        }

        $c->update(['credenciais' => ['token' => $token, 'segredo_dos_avisos' => $segredo]]);

        return "Ligado a {$hospedeiro->sistema->nome}; credenciais novas guardadas (cifradas).";
    }

    private function gravarConexao(Contratacao $c): string
    {
        $hospedeiro = $c->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');
        $credenciais = $c->credenciais ?? throw new FalhaNoSistema('As credenciais da ligação não estão guardadas.');

        ClienteDoSistema::para($hospedeiro->sistema)->put("empresas/{$hospedeiro->identificador}/{$c->sistema->codigo}", [
            'ativa' => true,
            'url' => ClienteDoSistema::para($c->sistema)->enderecoDoSistema(),
            'token' => $credenciais['token'] ?? '',
            'segredo_dos_avisos' => $credenciais['segredo_dos_avisos'] ?? '',
            'empresa' => $c->identificador,
            'unidade' => 'principal',
        ]);

        return "{$hospedeiro->sistema->nome} gravou a conexão.";
    }

    private function testar(Contratacao $c): string
    {
        $hospedeiro = $c->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');
        $resposta = ClienteDoSistema::para($hospedeiro->sistema)->post("empresas/{$hospedeiro->identificador}/{$c->sistema->codigo}/testar");
        $mensagem = is_string($resposta['mensagem'] ?? null) ? $resposta['mensagem'] : '';

        if (($resposta['ok'] ?? false) !== true) {
            throw new FalhaNoSistema('O teste da conexão não passou'.($mensagem !== '' ? ": {$mensagem}" : '.'));
        }

        return $mensagem !== '' ? $mensagem : 'A conexão respondeu.';
    }

    private function sincronizar(Contratacao $c): string
    {
        $hospedeiro = $c->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');
        $resposta = ClienteDoSistema::para($hospedeiro->sistema)->post("empresas/{$hospedeiro->identificador}/{$c->sistema->codigo}/sincronizar");

        if (($resposta['ok'] ?? false) !== true) {
            throw new FalhaNoSistema('A sincronização não começou.');
        }

        return 'Sincronização pedida.';
    }

    /**
     * Desfaz, na ordem inversa, os passos feitos nesta ativação.
     *
     * @param  list<array{chave: string, nome: string}>  $feitos
     */
    private function desfazer(Ativacao $ativacao, array $feitos, string $descricao): void
    {
        $c = $ativacao->contratacao;
        $hospedeiro = $c->dentroDe;

        foreach ($feitos as $passo) {
            $chave = $passo['chave'];

            try {
                $feito = true;

                if ($chave === 'empresa') {
                    ClienteDoSistema::para($c->sistema)->delete('empresas/'.$c->identificador);
                } elseif ($chave === 'ligacao' && $hospedeiro !== null) {
                    ClienteDoSistema::para($c->sistema)->delete("empresas/{$c->identificador}/ligacoes/{$hospedeiro->sistema->codigo}");
                } elseif ($chave === 'conexao' && $hospedeiro !== null) {
                    ClienteDoSistema::para($hospedeiro->sistema)->delete("empresas/{$hospedeiro->identificador}/{$c->sistema->codigo}");
                } else {
                    $feito = false;
                }
            } catch (Throwable $e) {
                $mensagem = $e instanceof FalhaNoSistema ? $e->getMessage() : 'erro inesperado.';
                $ativacao->marcarPasso($chave, SituacaoDoPasso::Feito, "Não deu para desfazer: {$mensagem}");
                Registros::registrar('ativacao.desfazer_falhou', "Ativação de {$descricao}: não deu para desfazer \"{$passo['nome']}\": {$mensagem}", $c->empresa, ['contratacao' => $c->id, 'ativacao' => $ativacao->id, 'passo' => $chave], $ativacao->usuario);

                continue;
            }

            if ($chave === 'ligacao') {
                $c->update(['credenciais' => null]);
            }

            $ativacao->marcarPasso($chave, SituacaoDoPasso::Desfeito, $feito ? 'Desfeito no sistema.' : 'Nada a desfazer.');
            Registros::registrar('ativacao.passo_desfeito', "Ativação de {$descricao}: desfez \"{$passo['nome']}\".", $c->empresa, ['contratacao' => $c->id, 'ativacao' => $ativacao->id, 'passo' => $chave], $ativacao->usuario);
        }
    }
}
