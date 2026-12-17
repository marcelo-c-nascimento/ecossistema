<?php

namespace App\Support\Integracao;

use App\Enums\SituacaoDaAtivacao;
use App\Enums\SituacaoDaEmpresa;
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
 *
 * Adoção (a empresa já existe no sistema, ligada do jeito antigo): o sistema não muda nada dela,
 * só grava o código e a marca do Ecossistema (a resposta vem com "adotada": true). O Ecossistema
 * passa a ler de lá o nome, os módulos, a demonstração e os serviços. No subsistema cuja conexão
 * já existe no hospedeiro, a ligação e as credenciais que já funcionam ficam como estão: nada é
 * gerado, gravado nem sincronizado.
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

        // O subsistema acompanha a demonstração do sistema onde roda.
        $contratacao->update(['situacao_da_ativacao' => SituacaoDaAtivacao::EmAndamento, ...($hospedeiro !== null ? ['demonstracao' => $hospedeiro->demonstracao] : [])]);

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

            // Subsistema: a conexão que o hospedeiro já tem decide (antes de mexer em qualquer coisa).
            if ($hospedeiro !== null) {
                $this->conferirConexaoExistente($ativacao);
            }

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

            if (($resposta['adotada'] ?? false) === true) {
                $ativacao->update(['dados' => [...$ativacao->dados, 'adotada' => true]]);

                return implode(' ', array_filter([
                    "Empresa {$c->identificador} adotada em {$sistema->nome}: nada dela mudou lá; ganhou o código e a marca do Ecossistema.",
                    $this->lerDoSistema($c, $resposta),
                    $this->manterSituacao($ativacao, $resposta),
                ], fn (string $parte): bool => $parte !== ''));
            }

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
            'ligacao' => $this->ligar($c, $ativacao),
            'conexao' => $this->gravarConexao($c, $ativacao),
            'teste' => $this->testar($c),
            'sincronizar' => $this->sincronizar($c, $ativacao),
            default => throw new FalhaNoSistema("Passo desconhecido: {$chave}."),
        };
    }

    /**
     * Subsistema: se o hospedeiro já tem a conexão com ele (ligada do jeito antigo), ela é
     * adotada como está. A conexão aponta para o identificador de uma ligação no subsistema (o
     * id_externo da ligação, que pode ser diferente do identificador da empresa lá, como na
     * clínica de demonstração): essa ligação tem de ser da empresa que está sendo adotada. Se não
     * for, falha antes de mexer em qualquer coisa, dizendo o que achou.
     */
    private function conferirConexaoExistente(Ativacao $ativacao): void
    {
        $c = $ativacao->contratacao;
        $hospedeiro = $c->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');
        $empresa = ClienteDoSistema::para($hospedeiro->sistema)->get('empresas/'.$hospedeiro->identificador);
        $conexao = $empresa['subsistemas'][$c->sistema->codigo] ?? null;

        if (! is_array($conexao) || ($conexao['ligado'] ?? false) !== true) {
            $ativacao->update(['dados' => [...$ativacao->dados, 'conexao_existente' => false]]);

            return;
        }

        $ligadaA = is_string($conexao['empresa'] ?? null) ? $conexao['empresa'] : '';
        $ligacao = Provisionamento::ligacaoNoSubsistema($c, $ligadaA);
        $daEmpresa = is_string($ligacao['identificador_externo'] ?? null) ? $ligacao['identificador_externo'] : null;

        if ($daEmpresa === null) {
            throw new FalhaNoSistema("{$hospedeiro->sistema->nome} já está ligado a {$c->sistema->nome} pela ligação \"{$ligadaA}\", mas a empresa \"{$c->identificador}\" de {$c->sistema->nome} não tem ligação com {$hospedeiro->sistema->nome}. Use o identificador da empresa de {$c->sistema->nome} que tem essa ligação (nada foi mudado).");
        }

        if ($daEmpresa !== $ligadaA) {
            throw new FalhaNoSistema("{$hospedeiro->sistema->nome} já está ligado a {$c->sistema->nome} pela ligação \"{$ligadaA}\", mas a empresa \"{$c->identificador}\" de {$c->sistema->nome} se liga a {$hospedeiro->sistema->nome} pela ligação \"{$daEmpresa}\". Use o identificador da empresa de {$c->sistema->nome} que tem a ligação \"{$ligadaA}\" (nada foi mudado).");
        }

        $c->update(['identificador_da_ligacao' => $ligadaA, 'sistema_da_ligacao' => is_string($ligacao['sistema'] ?? null) ? $ligacao['sistema'] : null]);
        $ativacao->update(['dados' => [...$ativacao->dados, 'conexao_existente' => true]]);
    }

    /**
     * Na adoção, o Ecossistema passa a ler do sistema o que lá existe: o nome que a empresa tem
     * nele, os módulos, a demonstração e (no sistema principal) os serviços ligados dentro dele.
     *
     * @param  array<string, mixed>  $empresa
     */
    private function lerDoSistema(Contratacao $c, array $empresa): string
    {
        $lidos = [];
        $atualizar = [];

        if (is_string($empresa['nome'] ?? null) && trim($empresa['nome']) !== '') {
            $atualizar['nome_no_sistema'] = mb_substr(trim($empresa['nome']), 0, 120);
            $lidos[] = 'o nome';
        }

        if (is_array($empresa['modulos'] ?? null)) {
            $chaves = $c->sistema->modulos->pluck('chave')->all();
            $desligados = [];

            foreach ($empresa['modulos'] as $chave => $ligado) {
                if (in_array($chave, $chaves, true) && $ligado === false) {
                    $desligados[$chave] = false;
                }
            }

            $atualizar['modulos'] = $desligados;
            $lidos[] = 'os módulos';
        }

        if (is_bool($empresa['demonstracao'] ?? null)) {
            $atualizar['demonstracao'] = $empresa['demonstracao'];
            $lidos[] = 'a demonstração';
        }

        $c->update($atualizar);

        if ($c->dentro_de_id === null && is_array($empresa['servicos'] ?? null)) {
            foreach ($c->sistema->podemLigarAqui() as $servico) {
                if ($servico->e_subsistema || ! array_key_exists($servico->codigo, $empresa['servicos'])) {
                    continue;
                }

                $ligado = $empresa['servicos'][$servico->codigo] === true;
                $dentro = Contratacao::query()->firstOrNew(['empresa_id' => $c->empresa_id, 'sistema_id' => $servico->id, 'dentro_de_id' => $c->id]);

                if (! $dentro->exists || $dentro->ligado !== $ligado) {
                    $dentro->fill(['ligado' => $ligado, 'mudou_em' => now()])->save();
                }
            }

            $lidos[] = 'os serviços';
        }

        return $lidos === [] ? '' : 'O Ecossistema leu de lá '.self::juntar($lidos).'.';
    }

    /**
     * Na adoção, a situação que a empresa tem no sistema fica: a suspensa lá continua suspensa, e
     * também no Ecossistema (senão o próximo envio a reativaria lá). Só o sistema principal decide
     * a situação da empresa no Ecossistema; num subsistema suspenso dentro de um sistema ativo, a
     * divergência fica avisada (suspender a empresa suspenderia também o sistema onde ele roda).
     *
     * @param  array<string, mixed>  $empresa
     */
    private function manterSituacao(Ativacao $ativacao, array $empresa): string
    {
        $c = $ativacao->contratacao;
        $nome = $c->sistema->nome;
        $doEcossistema = $c->empresa;
        $suspensaNoEcossistema = $doEcossistema->situacao === SituacaoDaEmpresa::Suspensa;

        if (($empresa['situacao'] ?? null) !== 'suspensa') {
            return $suspensaNoEcossistema && $c->dentro_de_id === null
                ? "Atenção: a empresa está ativa em {$nome}, mas suspensa no Ecossistema; o próximo envio a suspende lá (reative-a aqui para mantê-la ativa)."
                : '';
        }

        if ($suspensaNoEcossistema) {
            return "A empresa está suspensa em {$nome} e continua suspensa.";
        }

        if ($c->dentro_de_id !== null) {
            return "Atenção: a empresa está suspensa em {$nome}, mas ativa no Ecossistema; o próximo envio a reativa lá (suspenda a empresa aqui para mantê-la suspensa).";
        }

        $motivo = is_string($empresa['motivo_da_suspensao'] ?? null) && trim($empresa['motivo_da_suspensao']) !== ''
            ? mb_substr(trim($empresa['motivo_da_suspensao']), 0, 255)
            : "Suspensa em {$nome} antes da adoção.";

        $doEcossistema->update(['situacao' => SituacaoDaEmpresa::Suspensa, 'suspensa_em' => now(), 'motivo_da_suspensao' => $motivo]);
        Registros::registrar('empresa.suspensa', "A empresa {$doEcossistema->nome} ficou suspensa no Ecossistema, como está em {$nome} (lido na adoção): {$motivo}", $doEcossistema, ['contratacao' => $c->id, 'ativacao' => $ativacao->id, 'adocao' => true], $ativacao->usuario);

        return "A empresa está suspensa em {$nome}: continua suspensa, lá e no Ecossistema.";
    }

    /** @param  list<string>  $partes */
    private static function juntar(array $partes): string
    {
        $ultima = array_pop($partes);

        return $partes === [] ? (string) $ultima : implode(', ', $partes).' e '.$ultima;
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

    private function ligar(Contratacao $c, Ativacao $ativacao): string
    {
        $hospedeiro = $c->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');

        // A conexão que já funciona: a ligação fica como está, sem credenciais novas.
        if (($ativacao->dados['conexao_existente'] ?? false) === true) {
            ClienteDoSistema::para($c->sistema)->put("empresas/{$c->identificador}/ligacoes/".Provisionamento::sistemaDaLigacao($c), [
                // A ligação que já existe, com o identificador que ela usa (o da conexão do hospedeiro).
                'identificador_externo' => $c->identificador_da_ligacao ?? $hospedeiro->identificador,
                'ativa' => true,
                'principal' => true,
                'gerar_credenciais' => false,
            ]);

            return "A ligação de {$c->sistema->nome} com {$hospedeiro->sistema->nome} já existia: ficou como está, com o token e o segredo que já funcionam (nada foi gerado).";
        }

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

        // O identificador que a ligação ficou usando no subsistema: é por ele que o hospedeiro conecta.
        $identificador = $resposta['ligacao']['identificador_externo'] ?? null;
        $c->update([
            'credenciais' => ['token' => $token, 'segredo_dos_avisos' => $segredo],
            'identificador_da_ligacao' => is_string($identificador) && $identificador !== '' ? $identificador : $hospedeiro->identificador,
            'sistema_da_ligacao' => $hospedeiro->sistema->codigo,
        ]);

        return "Ligado a {$hospedeiro->sistema->nome}; credenciais novas guardadas (cifradas).";
    }

    private function gravarConexao(Contratacao $c, Ativacao $ativacao): string
    {
        $hospedeiro = $c->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');

        if (($ativacao->dados['conexao_existente'] ?? false) === true) {
            return "A conexão que {$hospedeiro->sistema->nome} já tem com {$c->sistema->nome} ficou como está.";
        }
        $credenciais = $c->credenciais ?? throw new FalhaNoSistema('As credenciais da ligação não estão guardadas.');

        ClienteDoSistema::para($hospedeiro->sistema)->put("empresas/{$hospedeiro->identificador}/{$c->sistema->codigo}", [
            'ativa' => true,
            'url' => ClienteDoSistema::para($c->sistema)->enderecoDoSistema(),
            'token' => $credenciais['token'] ?? '',
            'segredo_dos_avisos' => $credenciais['segredo_dos_avisos'] ?? '',
            // O identificador da ligação no subsistema (não o da empresa lá): é por ele que o
            // subsistema reconhece o hospedeiro.
            'empresa' => $c->identificador_da_ligacao ?? $hospedeiro->identificador,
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

    private function sincronizar(Contratacao $c, Ativacao $ativacao): string
    {
        $hospedeiro = $c->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');

        if (($ativacao->dados['conexao_existente'] ?? false) === true) {
            return 'A conexão já existia e segue sincronizando como antes: nada foi pedido agora.';
        }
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

        $conexaoExistente = ($ativacao->dados['conexao_existente'] ?? false) === true;

        foreach ($feitos as $passo) {
            $chave = $passo['chave'];

            try {
                $feito = true;

                if ($conexaoExistente && in_array($chave, ['ligacao', 'conexao'], true)) {
                    // A ligação e a conexão que já funcionavam não são desfeitas (nada foi mudado nelas).
                    $feito = false;
                } elseif ($chave === 'empresa') {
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

            if ($chave === 'ligacao' && ! $conexaoExistente) {
                $c->update(['credenciais' => null, 'identificador_da_ligacao' => null, 'sistema_da_ligacao' => null]);
            }

            $ativacao->marcarPasso($chave, SituacaoDoPasso::Desfeito, $feito ? 'Desfeito no sistema.' : 'Nada a desfazer.');
            Registros::registrar('ativacao.passo_desfeito', "Ativação de {$descricao}: desfez \"{$passo['nome']}\".", $c->empresa, ['contratacao' => $c->id, 'ativacao' => $ativacao->id, 'passo' => $chave], $ativacao->usuario);
        }
    }
}
