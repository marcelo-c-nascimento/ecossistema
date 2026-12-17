<?php

namespace App\Http\Controllers;

use App\Enums\SituacaoDaAtivacao;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\GrupoDeEmpresas;
use App\Models\Sistema;
use App\Support\Integracao\ClienteDoSistema;
use App\Support\Integracao\FalhaNoSistema;
use App\Support\Listas\ListaDaTela;
use App\Support\Registros\Registros;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * O que um sistema deixa ver e mudar pelo Ecossistema além da ativação (Etapa 3: o que era da
 * Plataforma do Encorpus), sempre pela API dele e conforme o que ele informa em
 * `estado.caracteristicas`: por empresa, os domínios, o grupo e a conexão com o subsistema
 * ligado dentro dele; no sistema, o Coolify e as perguntas ao Assistente; e os registros do
 * sistema. Os dados ficam no sistema; aqui só se lê e se pede, e cada pedido fica nos Registros.
 */
class PlataformaDoSistemaController extends Controller
{
    /** Os subsistemas ligados que respondem: a empresa está neles (ativada ou ligada do jeito antigo). */
    private const SITUACOES_LIGADAS = [SituacaoDaAtivacao::Ativada, SituacaoDaAtivacao::Antiga];

    /**
     * O painel da empresa no sistema (JSON, lido pela tela da empresa depois de abrir): os
     * domínios, o Coolify, o resumo do sistema, o grupo dos dois lados e as conexões dos
     * subsistemas. Sem nada disso no sistema, `disponivel: false` (a tela não mostra o cartão).
     */
    public function painel(Empresa $empresa, Contratacao $contratacao): JsonResponse
    {
        $this->daEmpresa($empresa, $contratacao);
        $sistema = $contratacao->sistema;
        $tem = fn (string $chave): bool => self::tem($sistema, $chave);
        $conexoes = $this->conexoes($contratacao);

        if ((! $tem('dominios') && ! $tem('grupo') && $conexoes === []) || ! $sistema->temApi() || ! $this->respondeNoSistema($contratacao)) {
            return response()->json(['disponivel' => false]);
        }

        $painel = [
            'disponivel' => true,
            'sistema' => $sistema->nome,
            'identificador' => $contratacao->identificador,
            'dominios' => null,
            'grupo' => null,
            'conexoes' => $conexoes,
            'erro' => null,
        ];

        try {
            $cliente = ClienteDoSistema::para($sistema);

            if ($tem('dominios')) {
                $painel['dominios'] = $cliente->get("empresas/{$contratacao->identificador}/dominios");
            }

            if ($tem('grupo')) {
                $painel['grupo'] = [
                    'noSistema' => $cliente->get("empresas/{$contratacao->identificador}/grupo"),
                    'noEcossistema' => $empresa->grupo?->nome,
                ];
            }
        } catch (FalhaNoSistema $erro) {
            $painel['erro'] = $erro->getMessage();
        }

        return response()->json($painel);
    }

    public function adicionarDominio(Request $request, Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        $this->comCaracteristica($empresa, $contratacao, 'dominios');
        $dados = $request->validate(['dominio' => ['required', 'string', 'max:253'], 'principal' => ['nullable', 'boolean']], [], ['dominio' => 'domínio']);

        $resposta = $this->pedir($contratacao, 'post', "empresas/{$contratacao->identificador}/dominios", ['dominio' => $dados['dominio'], 'principal' => (bool) ($dados['principal'] ?? false)], 'dominio');
        $host = (string) ($resposta['dominio']['dominio'] ?? $dados['dominio']);
        Registros::registrar('sistema.dominio_adicionado', "Adicionou o domínio {$host} a {$empresa->nome} em {$contratacao->sistema->nome}.", $empresa, ['contratacao' => $contratacao->id, 'dominio' => $host]);

        return $this->voltar($resposta, filled($resposta['aviso'] ?? null) ? 'warning' : 'success', "Domínio {$host} adicionado.");
    }

    public function removerDominio(Empresa $empresa, Contratacao $contratacao, int $dominio): RedirectResponse
    {
        $this->comCaracteristica($empresa, $contratacao, 'dominios');
        $resposta = $this->pedir($contratacao, 'delete', "empresas/{$contratacao->identificador}/dominios/{$dominio}", null, 'dominios');
        Registros::registrar('sistema.dominio_removido', "Removeu um domínio de {$empresa->nome} em {$contratacao->sistema->nome}: {$this->mensagem($resposta, '')}", $empresa, ['contratacao' => $contratacao->id, 'dominio' => $dominio]);

        return $this->voltar($resposta, filled($resposta['aviso'] ?? null) ? 'warning' : 'success', 'Domínio removido.');
    }

    public function tornarPrincipal(Empresa $empresa, Contratacao $contratacao, int $dominio): RedirectResponse
    {
        $this->comCaracteristica($empresa, $contratacao, 'dominios');
        $resposta = $this->pedir($contratacao, 'post', "empresas/{$contratacao->identificador}/dominios/{$dominio}/principal", [], 'dominios');
        $host = (string) ($resposta['dominio']['dominio'] ?? $dominio);
        Registros::registrar('sistema.dominio_principal', "Tornou {$host} o domínio principal de {$empresa->nome} em {$contratacao->sistema->nome}.", $empresa, ['contratacao' => $contratacao->id, 'dominio' => $host]);

        return $this->voltar($resposta, 'success', "{$host} é agora o domínio principal.");
    }

    public function conferirDominio(Empresa $empresa, Contratacao $contratacao, int $dominio): RedirectResponse
    {
        $this->comCaracteristica($empresa, $contratacao, 'dominios');
        $resposta = $this->pedir($contratacao, 'post', "empresas/{$contratacao->identificador}/dominios/{$dominio}/conferir", [], 'dominios');

        return $this->voltar($resposta, ($resposta['situacao'] ?? null) === 'aponta' ? 'success' : 'warning', 'DNS conferido.');
    }

    /**
     * Leva ao sistema o grupo que a empresa tem no Ecossistema (sem grupo no Ecossistema, a
     * empresa sai do grupo no sistema). O Ecossistema não muda nada do seu lado.
     */
    public function levarGrupo(Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        $this->comCaracteristica($empresa, $contratacao, 'grupo');
        $nome = $empresa->grupo?->nome;
        $resposta = $this->pedir($contratacao, 'put', "empresas/{$contratacao->identificador}/grupo", ['grupo' => $nome], 'grupo');
        Registros::registrar('sistema.grupo_levado', $nome === null
            ? "Tirou {$empresa->nome} do grupo em {$contratacao->sistema->nome} (no Ecossistema ela não tem grupo)."
            : "Levou o grupo {$nome} de {$empresa->nome} a {$contratacao->sistema->nome}.", $empresa, ['contratacao' => $contratacao->id, 'grupo' => $nome]);

        return $this->voltar($resposta, 'success', 'Grupo enviado.');
    }

    /**
     * Traz para o Ecossistema o grupo que a empresa tem no sistema (o grupo de mesmo nome, ou um
     * novo). Nada muda no sistema.
     */
    public function trazerGrupo(Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        $this->comCaracteristica($empresa, $contratacao, 'grupo');
        $resposta = $this->pedir($contratacao, 'get', "empresas/{$contratacao->identificador}/grupo", null, 'grupo');
        $nome = is_string($resposta['nome'] ?? null) ? trim((string) preg_replace('/\s+/', ' ', $resposta['nome'])) : '';

        if ($nome === '') {
            throw ValidationException::withMessages(['grupo' => "Em {$contratacao->sistema->nome}, a empresa não está em nenhum grupo: nada a trazer."]);
        }

        $grupo = GrupoDeEmpresas::query()->whereRaw('lower(nome) = ?', [mb_strtolower($nome)])->first() ?? GrupoDeEmpresas::query()->create(['nome' => mb_substr($nome, 0, 120)]);
        $anterior = $empresa->grupo?->nome;
        $empresa->update(['grupo_id' => $grupo->id]);
        Registros::registrar('empresa.alterada', "Trouxe de {$contratacao->sistema->nome} o grupo {$grupo->nome} para {$empresa->nome}".($anterior !== null ? " (antes: {$anterior})" : '').'.', $empresa, ['campos' => ['grupo_id'], 'contratacao' => $contratacao->id]);

        return back()->with('toast', ['type' => 'success', 'message' => "{$empresa->nome} está no grupo {$grupo->nome} também no Ecossistema."]);
    }

    /** "Testar a conexão" de um subsistema ligado dentro do sistema (a mesma do passo da ativação). */
    public function testarConexao(Empresa $empresa, Contratacao $contratacao, Contratacao $dentro): RedirectResponse
    {
        $this->subsistemaLigado($empresa, $contratacao, $dentro);
        $resposta = $this->pedir($contratacao, 'post', "empresas/{$contratacao->identificador}/{$dentro->sistema->codigo}/testar", [], 'conexao');
        $ok = ($resposta['ok'] ?? false) === true;
        Registros::registrar('sistema.conexao_testada', "Testou a conexão de {$dentro->sistema->nome} em {$contratacao->sistema->nome} de {$empresa->nome}: ".($ok ? 'ok' : 'com problema').'.', $empresa, ['contratacao' => $dentro->id]);

        return $this->voltar($resposta, $ok ? 'success' : 'warning', $ok ? 'A conexão respondeu.' : 'A conexão não respondeu.');
    }

    /** "Sincronizar agora" de um subsistema ligado dentro do sistema. */
    public function sincronizarConexao(Empresa $empresa, Contratacao $contratacao, Contratacao $dentro): RedirectResponse
    {
        $this->subsistemaLigado($empresa, $contratacao, $dentro);
        $resposta = $this->pedir($contratacao, 'post', "empresas/{$contratacao->identificador}/{$dentro->sistema->codigo}/sincronizar", [], 'conexao');
        Registros::registrar('sistema.conexao_sincronizada', "Sincronizou {$dentro->sistema->nome} em {$contratacao->sistema->nome} de {$empresa->nome}.", $empresa, ['contratacao' => $dentro->id]);

        $detalhe = isset($resposta['contatos']) && is_numeric($resposta['contatos']) ? " {$resposta['contatos']} contato(s) enviados." : '';

        return back()->with('toast', ['type' => 'success', 'message' => "Sincronização feita.{$detalhe}"]);
    }

    /** O estado do Coolify do sistema (JSON, lido por Sistemas › o sistema). */
    public function coolify(Sistema $sistema): JsonResponse
    {
        if (! self::tem($sistema, 'coolify') || ! $sistema->temApi()) {
            return response()->json(['disponivel' => false]);
        }

        try {
            return response()->json(['disponivel' => true, 'erro' => null, ...ClienteDoSistema::para($sistema)->get('coolify/estado')]);
        } catch (FalhaNoSistema $erro) {
            return response()->json(['disponivel' => true, 'erro' => $erro->getMessage()]);
        }
    }

    /** "Aplicar no Coolify": o deploy que faz o servidor responder pelos domínios novos. */
    public function aplicarNoCoolify(Sistema $sistema): RedirectResponse
    {
        abort_unless(self::tem($sistema, 'coolify'), 404);

        try {
            $resposta = ClienteDoSistema::para($sistema)->post('coolify/aplicar');
        } catch (FalhaNoSistema $erro) {
            Registros::registrar('sistema.coolify_falhou', "Pediu o deploy de {$sistema->nome} no Coolify: {$erro->getMessage()}", $sistema);

            return back()->with('toast', ['type' => 'warning', 'message' => $erro->getMessage()]);
        }

        Registros::registrar('sistema.coolify_aplicado', "Pediu o deploy de {$sistema->nome} no Coolify.", $sistema);

        return $this->voltar($resposta, 'success', 'Deploy pedido.');
    }

    /** Sistemas › o sistema › Perguntas ao assistente: as que pedem melhora no manual, de todas as empresas. */
    public function assistente(Request $request, Sistema $sistema): Response
    {
        abort_unless(self::tem($sistema, 'assistente'), 404);
        $filtro = $request->filled('empresa') ? (string) $request->query('empresa') : null;
        $dados = ['perguntas' => [], 'dias' => null, 'empresas' => []];
        $erro = null;

        try {
            $dados = [...$dados, ...ClienteDoSistema::para($sistema)->get('assistente/perguntas'.($filtro !== null ? '?'.http_build_query(['empresa' => $filtro]) : ''))];
        } catch (FalhaNoSistema $falha) {
            $erro = $falha->getMessage();
        }

        $noEcossistema = $this->empresasPeloIdentificador($sistema);

        return Inertia::render('sistemas/Assistente', [
            'sistema' => ['id' => $sistema->id, 'nome' => $sistema->nome],
            'perguntas' => array_map(fn (array $p): array => [...$p, 'empresaId' => $noEcossistema[$p['empresa']['identificador'] ?? ''] ?? null], is_array($dados['perguntas']) ? array_values($dados['perguntas']) : []),
            'dias' => $dados['dias'],
            'empresas' => is_array($dados['empresas']) ? array_values($dados['empresas']) : [],
            'filtro' => $filtro,
            'erro' => $erro,
        ]);
    }

    /**
     * Registros › o sistema: os registros que o sistema guarda (o que a plataforma, os comandos e
     * a API do Ecossistema fizeram nele), paginados e ordenados lá. As chamadas da API ficam de
     * fora, a menos que se peça.
     */
    public function registros(Request $request, Sistema $sistema): Response
    {
        abort_unless(self::tem($sistema, 'registros'), 404);
        $lista = ListaDaTela::doPedido($request, ['em' => 'em', 'acao' => 'acao', 'quem' => 'quem'], porPagina: 50);
        $empresa = $request->filled('empresa') ? (string) $request->query('empresa') : null;
        $chamadas = $request->boolean('chamadas');
        $consulta = array_filter([
            'ordenar' => $lista->ordenar,
            'sentido' => $lista->ordenar !== null ? $lista->sentido : null,
            'pagina' => (string) $lista->pagina,
            'por_pagina' => (string) $lista->porPagina,
            'empresa' => $empresa,
            'chamadas' => $chamadas ? '1' : '0',
        ], fn (?string $valor): bool => $valor !== null);
        $dados = null;
        $erro = null;

        try {
            $dados = ClienteDoSistema::para($sistema)->get('registros?'.http_build_query($consulta));
        } catch (FalhaNoSistema $falha) {
            $erro = $falha->getMessage();
        }

        $noEcossistema = $this->empresasPeloIdentificador($sistema);
        $registros = is_array($dados['registros'] ?? null) ? array_values($dados['registros']) : [];

        return Inertia::render('RegistrosDoSistema', [
            'sistema' => ['id' => $sistema->id, 'nome' => $sistema->nome],
            'sistemas' => self::comRegistros(),
            'registros' => array_map(fn (array $r): array => [...$r, 'empresaId' => is_array($r['empresa'] ?? null) ? ($noEcossistema[$r['empresa']['identificador'] ?? ''] ?? null) : null], $registros),
            'pagina' => $dados['pagina'] ?? ['current_page' => 1, 'last_page' => 1, 'per_page' => $lista->porPagina, 'total' => 0, 'from' => null, 'to' => null],
            'lista' => is_array($dados['lista'] ?? null) ? $dados['lista'] : $lista->paraATela(),
            'empresas' => is_array($dados['empresas'] ?? null) ? array_values($dados['empresas']) : [],
            'filtros' => ['empresa' => $empresa, 'chamadas' => $chamadas],
            'erro' => $erro,
        ]);
    }

    /**
     * Os sistemas que mostram os registros deles no Ecossistema (as abas de Registros).
     *
     * @return list<array{id: int, nome: string}>
     */
    public static function comRegistros(): array
    {
        return array_values(Sistema::query()->orderBy('nome')->get()
            ->filter(fn (Sistema $s): bool => self::tem($s, 'registros') && $s->temApi())
            ->map(fn (Sistema $s): array => ['id' => $s->id, 'nome' => $s->nome])->all());
    }

    /** O sistema informou (no último `GET estado`) que tem esta característica. */
    public static function tem(Sistema $sistema, string $chave): bool
    {
        return ($sistema->estado['caracteristicas'][$chave] ?? false) === true;
    }

    /**
     * Os subsistemas ligados dentro desta contratação, com o que o sistema diz deles.
     *
     * @return list<array{id: int, nome: string}>
     */
    private function conexoes(Contratacao $contratacao): array
    {
        return array_values($contratacao->dentro()->with('sistema')->get()
            ->filter(fn (Contratacao $d): bool => $d->eSubsistema() && in_array($d->situacao_da_ativacao, self::SITUACOES_LIGADAS, true))
            ->map(fn (Contratacao $d): array => ['id' => $d->id, 'nome' => $d->sistema->nome])->all());
    }

    /**
     * O identificador da empresa no sistema => o id dela no Ecossistema (para o nome virar link).
     *
     * @return array<string, int>
     */
    private function empresasPeloIdentificador(Sistema $sistema): array
    {
        return Contratacao::query()->where('sistema_id', $sistema->id)->whereNull('dentro_de_id')->whereNotNull('identificador')
            ->pluck('empresa_id', 'identificador')->map(fn ($id): int => (int) $id)->all();
    }

    private function daEmpresa(Empresa $empresa, Contratacao $contratacao): void
    {
        abort_unless($contratacao->empresa_id === $empresa->id && $contratacao->dentro_de_id === null, 404);
    }

    /** A empresa está no sistema (ativada ou ligada do jeito antigo), com o identificador. */
    private function respondeNoSistema(Contratacao $contratacao): bool
    {
        return $contratacao->identificador !== null && in_array($contratacao->situacao_da_ativacao, self::SITUACOES_LIGADAS, true);
    }

    private function comCaracteristica(Empresa $empresa, Contratacao $contratacao, string $chave): void
    {
        $this->daEmpresa($empresa, $contratacao);
        abort_unless(self::tem($contratacao->sistema, $chave), 404);

        if (! $this->respondeNoSistema($contratacao)) {
            throw ValidationException::withMessages([$chave => "Ative {$contratacao->sistema->nome} nesta empresa primeiro."]);
        }
    }

    private function subsistemaLigado(Empresa $empresa, Contratacao $contratacao, Contratacao $dentro): void
    {
        $this->daEmpresa($empresa, $contratacao);
        abort_unless($dentro->dentro_de_id === $contratacao->id && $dentro->eSubsistema(), 404);

        if (! $this->respondeNoSistema($contratacao) || ! in_array($dentro->situacao_da_ativacao, self::SITUACOES_LIGADAS, true)) {
            throw ValidationException::withMessages(['conexao' => "Ative {$dentro->sistema->nome} nesta empresa primeiro."]);
        }
    }

    /**
     * Um pedido ao sistema; a recusa dele (4xx/5xx) vira o erro do campo, com a mensagem dele.
     *
     * @param  'get'|'post'|'put'|'delete'  $metodo
     * @param  array<string, mixed>|null  $corpo
     * @return array<string, mixed>
     */
    private function pedir(Contratacao $contratacao, string $metodo, string $caminho, ?array $corpo, string $campo): array
    {
        try {
            $cliente = ClienteDoSistema::para($contratacao->sistema);

            return match ($metodo) {
                'get' => $cliente->get($caminho),
                'delete' => $cliente->delete($caminho),
                'put' => $cliente->put($caminho, $corpo ?? []),
                'post' => $cliente->post($caminho, $corpo ?? []),
            };
        } catch (FalhaNoSistema $erro) {
            throw ValidationException::withMessages([$campo => $erro->getMessage()]);
        }
    }

    /**
     * @param  array<string, mixed>  $resposta
     */
    private function mensagem(array $resposta, string $padrao): string
    {
        return is_string($resposta['mensagem'] ?? null) && $resposta['mensagem'] !== '' ? $resposta['mensagem'] : $padrao;
    }

    /**
     * @param  array<string, mixed>  $resposta
     */
    private function voltar(array $resposta, string $tipo, string $padrao): RedirectResponse
    {
        return back()->with('toast', ['type' => $tipo, 'message' => $this->mensagem($resposta, $padrao)]);
    }
}
