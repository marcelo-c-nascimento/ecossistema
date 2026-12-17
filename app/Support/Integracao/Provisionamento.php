<?php

namespace App\Support\Integracao;

use App\Enums\SituacaoDaEmpresa;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\Sistema;
use App\Support\Registros\Registros;
use Illuminate\Support\Arr;
use Throwable;

/**
 * As chamadas do contrato da Etapa 2 a partir de uma contratação: o corpo da empresa (PUT
 * empresas/{identificador}), a ligação do subsistema, a conexão no hospedeiro e o envio do que
 * mudou (módulos, serviços, situação) para uma contratação já ativada.
 */
class Provisionamento
{
    /**
     * O corpo do PUT empresas/{identificador} no sistema da contratação (sistema principal ou
     * subsistema). O serviço não tem corpo próprio: vai no mapa do hospedeiro.
     *
     * @param  array{nome?: string, email?: string}|null  $administrador
     * @return array<string, mixed>
     */
    public static function corpoDaEmpresa(Contratacao $contratacao, ?array $administrador = null): array
    {
        $empresa = $contratacao->empresa;
        $principal = $contratacao->dentro_de_id === null ? $contratacao : $contratacao->dentroDe;
        $suspensa = $empresa->situacao === SituacaoDaEmpresa::Suspensa;
        // O sistema principal desligado fica suspenso nele (nada é apagado).
        $desligado = $contratacao->dentro_de_id === null && ! $contratacao->ligado;

        $corpo = [
            'codigo' => $empresa->codigo,
            // A empresa adotada fica com o nome que tem no sistema (lido na adoção).
            'nome' => $contratacao->nome_no_sistema ?? $empresa->nome,
            'situacao' => $suspensa || $desligado ? 'suspensa' : 'ativa',
            'motivo_da_suspensao' => $suspensa ? $empresa->motivo_da_suspensao : ($desligado ? 'Sistema desligado no Ecossistema.' : null),
            'modulos' => $contratacao->mapaDeModulos(),
            // O subsistema acompanha o sistema onde roda.
            'demonstracao' => $principal !== null ? $principal->demonstracao : $contratacao->demonstracao,
            'servicos' => $principal !== null ? self::mapaDeServicos($principal) : [],
        ];

        if ($administrador !== null && filled($administrador['nome'] ?? null) && filled($administrador['email'] ?? null)) {
            $corpo['administrador'] = Arr::only($administrador, ['nome', 'email']);
        }

        return $corpo;
    }

    /**
     * Os serviços dentro de um sistema contratado: ligado e ativado (ou ligado do jeito antigo) =
     * true. O serviço ausente no mapa fica desligado no sistema.
     *
     * @return array<string, bool>
     */
    public static function mapaDeServicos(Contratacao $principal): array
    {
        $mapa = [];

        foreach ($principal->dentro()->with('sistema')->get() as $dentro) {
            if ($dentro->eServico()) {
                $mapa[$dentro->sistema->codigo] = $dentro->ligado;
            }
        }

        ksort($mapa);

        return $mapa;
    }

    /**
     * O mapa de serviços também vai a cada subsistema ativado dentro do mesmo sistema: é ele que
     * atende o serviço dentro do hospedeiro (o Suporte e os enfeites do Encorpus vêm do Conectus).
     *
     * @return list<string> os nomes dos subsistemas que receberam
     */
    public static function servicosAosSubsistemas(Contratacao $hospedeiro): array
    {
        $nomes = [];

        foreach ($hospedeiro->dentro()->with(['sistema', 'empresa', 'dentroDe'])->get() as $sub) {
            if ($sub->eServico() || ! $sub->ativada()) {
                continue;
            }

            ClienteDoSistema::para($sub->sistema)->put('empresas/'.$sub->identificador, self::corpoDaEmpresa($sub));
            $nomes[] = $sub->sistema->nome;
        }

        return $nomes;
    }

    /**
     * Subsistema: a ligação da empresa (pelo identificador dela no subsistema) com o sistema onde
     * roda, como o subsistema a devolve; nula se a empresa não existe lá ou não tem essa ligação.
     *
     * @return array<string, mixed>|null
     */
    public static function ligacaoNoSubsistema(Contratacao $contratacao, ?string $identificador = null): ?array
    {
        $hospedeiro = $contratacao->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');

        try {
            $empresa = ClienteDoSistema::para($contratacao->sistema)->get('empresas/'.$contratacao->identificador);
        } catch (FalhaNoSistema $e) {
            if ($e->status === 404) {
                return null;
            }

            throw $e;
        }

        $ligacoes = array_values(array_filter(is_array($empresa['ligacoes'] ?? null) ? $empresa['ligacoes'] : [], is_array(...)));

        // A ligação com o identificador que a conexão usa, de qualquer sistema ligado (a clínica de
        // demonstração se liga pelo sistema "encorpus-demonstracao", não pelo "encorpus").
        foreach ($identificador !== null && $identificador !== '' ? $ligacoes : [] as $ligacao) {
            if (($ligacao['identificador_externo'] ?? null) === $identificador) {
                return $ligacao;
            }
        }

        foreach ($ligacoes as $ligacao) {
            if (($ligacao['sistema'] ?? null) === $hospedeiro->sistema->codigo) {
                return $ligacao;
            }
        }

        return null;
    }

    /** O sistema ligado dono da ligação no subsistema: o guardado ou, sem ele, o do hospedeiro. */
    public static function sistemaDaLigacao(Contratacao $contratacao): string
    {
        $hospedeiro = $contratacao->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');

        return is_string($contratacao->sistema_da_ligacao) && $contratacao->sistema_da_ligacao !== '' ? $contratacao->sistema_da_ligacao : $hospedeiro->sistema->codigo;
    }

    /**
     * Subsistema: o identificador que a ligação usa no subsistema (é por ele que o hospedeiro
     * conecta). Guardado na ativação; numa contratação ativada antes de ele ser guardado, é lido
     * do subsistema (e guardado); sem ligação lá, o do hospedeiro (o que a ativação usa).
     */
    public static function identificadorDaLigacao(Contratacao $contratacao): string
    {
        if (is_string($contratacao->identificador_da_ligacao) && $contratacao->identificador_da_ligacao !== '') {
            return $contratacao->identificador_da_ligacao;
        }

        $hospedeiro = $contratacao->dentroDe ?? throw new FalhaNoSistema('Subsistema sem o sistema onde roda.');
        $ligacao = self::ligacaoNoSubsistema($contratacao);
        $lida = $ligacao['identificador_externo'] ?? null;

        if (is_string($lida) && $lida !== '') {
            $contratacao->update(['identificador_da_ligacao' => $lida, 'sistema_da_ligacao' => is_string($ligacao['sistema'] ?? null) ? $ligacao['sistema'] : null]);

            return $lida;
        }

        return (string) $hospedeiro->identificador;
    }

    /**
     * Manda o estado atual de uma contratação já ativada ao sistema e registra o resultado
     * (módulos, serviços, situação, desligar e religar). Nunca apaga nada no sistema.
     *
     * @return array{ok: bool, sistema: string, mensagem: string}
     */
    public static function enviar(Contratacao $contratacao, string $motivo): array
    {
        $contratacao->loadMissing(['sistema', 'empresa', 'dentroDe.sistema']);
        $nome = $contratacao->sistema->nome;
        $empresa = $contratacao->empresa;

        try {
            if ($contratacao->eServico()) {
                $hospedeiro = $contratacao->dentroDe ?? throw new FalhaNoSistema('Serviço sem sistema.');
                ClienteDoSistema::para($hospedeiro->sistema)->put('empresas/'.$hospedeiro->identificador, self::corpoDaEmpresa($hospedeiro));
                self::servicosAosSubsistemas($hospedeiro);
                $nome = "{$contratacao->sistema->nome} em {$hospedeiro->sistema->nome}";
            } elseif ($contratacao->eSubsistema()) {
                $hospedeiro = $contratacao->dentroDe ?? throw new FalhaNoSistema('Subsistema sem sistema.');
                $cliente = ClienteDoSistema::para($contratacao->sistema);
                $cliente->put('empresas/'.$contratacao->identificador, self::corpoDaEmpresa($contratacao));
                $ativa = $contratacao->ligado && $hospedeiro->ligado;
                $ligacao = self::identificadorDaLigacao($contratacao);
                $cliente->put("empresas/{$contratacao->identificador}/ligacoes/".self::sistemaDaLigacao($contratacao), [
                    'identificador_externo' => $ligacao,
                    'ativa' => $ativa,
                    'principal' => true,
                    'gerar_credenciais' => false,
                ]);
                // Sem o endereço e a unidade: o hospedeiro mantém os que já usa (a conexão adotada segue igual).
                ClienteDoSistema::para($hospedeiro->sistema)->put("empresas/{$hospedeiro->identificador}/{$contratacao->sistema->codigo}", [
                    'ativa' => $ativa,
                    'empresa' => $ligacao,
                ]);
                $nome = "{$contratacao->sistema->nome} em {$hospedeiro->sistema->nome}";
            } else {
                $resposta = ClienteDoSistema::para($contratacao->sistema)->put('empresas/'.$contratacao->identificador, self::corpoDaEmpresa($contratacao));
                $contratacao->endereco = self::enderecoDaResposta($resposta) ?? $contratacao->endereco;
            }
        } catch (Throwable $e) {
            $mensagem = $e instanceof FalhaNoSistema ? $e->getMessage() : 'Erro inesperado ao falar com o sistema.';
            $contratacao->update(['erro_no_envio' => $mensagem]);
            Registros::registrar('integracao.envio_falhou', "Não conseguiu mandar a {$nome} de {$empresa->nome} ({$motivo}): {$mensagem}", $empresa, ['contratacao' => $contratacao->id, 'motivo' => $motivo]);

            return ['ok' => false, 'sistema' => $nome, 'mensagem' => $mensagem];
        }

        $contratacao->update(['enviada_em' => now(), 'erro_no_envio' => null]);
        Registros::registrar('integracao.enviado', "Mandou a {$nome} de {$empresa->nome} ({$motivo}).", $empresa, ['contratacao' => $contratacao->id, 'motivo' => $motivo]);

        return ['ok' => true, 'sistema' => $nome, 'mensagem' => 'Recebido.'];
    }

    /**
     * Manda a situação da empresa (suspensa ou ativa) a cada sistema e subsistema ativado.
     *
     * @return list<array{ok: bool, sistema: string, mensagem: string}>
     */
    public static function enviarSituacao(Empresa $empresa, string $motivo): array
    {
        $resultados = [];
        $contratacoes = Contratacao::query()->with(['sistema', 'empresa', 'dentroDe.sistema'])
            ->where('empresa_id', $empresa->id)->orderByRaw('dentro_de_id nulls first')->orderBy('id')->get();

        foreach ($contratacoes as $c) {
            if ($c->ativada() && ! $c->eServico()) {
                $resultados[] = self::enviar($c, $motivo);
            }
        }

        return $resultados;
    }

    /**
     * O endereço de acesso da empresa numa resposta do sistema (enderecos.principal), só http(s).
     *
     * @param  array<string, mixed>  $empresa
     */
    public static function enderecoDaResposta(array $empresa): ?string
    {
        $principal = $empresa['enderecos']['principal'] ?? null;

        return is_string($principal) && preg_match('#^https?://#i', $principal) === 1 ? mb_substr(rtrim($principal, '/'), 0, 255) : null;
    }

    /** O endereço principal da empresa num sistema (o que ele devolve em enderecos.principal). */
    public static function enderecoPrincipal(Sistema $sistema, string $identificador): string
    {
        $empresa = ClienteDoSistema::para($sistema)->get('empresas/'.$identificador);
        $principal = $empresa['enderecos']['principal'] ?? null;

        if (! is_string($principal) || $principal === '') {
            throw new FalhaNoSistema("{$sistema->nome} não informou o endereço principal da empresa {$identificador}.");
        }

        return rtrim($principal, '/');
    }
}
