<?php

namespace App\Http\Controllers;

use App\Models\Contratacao;
use App\Models\ModuloDoSistema;
use App\Models\Sistema;
use App\Support\Integracao\ClienteDoSistema;
use App\Support\Integracao\FalhaNoSistema;
use App\Support\Integracao\TelasDoConectus;
use App\Support\Registros\Registros;
use App\Support\VersaoDoCodigo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sistemas: o cadastro único. Cada item é Sistema, Subsistema e/ou Serviço. O Subsistema diz em
 * quais sistemas pode ser ligado; o Serviço pode ser ligado em qualquer Sistema. Cada um tem a
 * conexão com a API dele (endereço e segredo), os módulos que tem e as empresas que o têm.
 */
class SistemasController extends Controller
{
    public function index(): Response
    {
        $empresas = Contratacao::query()->where('ligado', true)
            ->selectRaw('sistema_id, count(distinct empresa_id) as total')->groupBy('sistema_id')->pluck('total', 'sistema_id');

        return Inertia::render('sistemas/Index', [
            'sistemas' => Sistema::query()->with('ligaEm:id,nome')->withCount('modulos')->orderBy('nome')->get()
                ->map(fn (Sistema $s) => [
                    'id' => $s->id,
                    'nome' => $s->nome,
                    'codigo' => $s->codigo,
                    'papeis' => $s->papeis(),
                    'ligaEm' => $s->soServico() ? ['Qualquer sistema'] : $s->ligaEm->pluck('nome')->all(),
                    'modulos' => $s->modulos_count,
                    'temApi' => $s->temApi(),
                    'empresas' => (int) ($empresas[$s->id] ?? 0),
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('sistemas/Form', ['opcoesDeOndeLigar' => $this->opcoesDeOndeLigar()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validar($request);

        $sistema = Sistema::query()->create(collect($dados)->except('liga_em')->all());
        $sistema->ligaEm()->sync($dados['liga_em']);

        Registros::registrar('sistema.criado', "Cadastrou {$sistema->nome} (".implode(', ', $sistema->papeis()).').', $sistema, ['codigo' => $sistema->codigo]);

        return to_route('sistemas.show', $sistema)->with('toast', ['type' => 'success', 'message' => 'Cadastrado. Preencha a conexão com o sistema e os módulos.']);
    }

    public function show(Sistema $sistema): Response
    {
        $contratacoes = Contratacao::query()->with(['empresa:id,nome,codigo,situacao', 'dentroDe.sistema:id,nome'])
            ->where('sistema_id', $sistema->id)->get()->sortBy(fn (Contratacao $c) => mb_strtolower($c->empresa->nome))->values();
        $desligados = [];

        foreach ($contratacoes as $c) {
            foreach ($c->modulos as $chave => $ligado) {
                if ($ligado === false) {
                    $desligados[$chave] = ($desligados[$chave] ?? 0) + 1;
                }
            }
        }

        $estado = $sistema->estado ?? [];

        return Inertia::render('sistemas/Show', [
            'sistema' => [
                ...$sistema->only(['id', 'nome', 'codigo', 'descricao', 'e_sistema', 'e_subsistema', 'e_servico', 'endereco_da_api', 'pede_administrador']),
                'papeis' => $sistema->papeis(),
                'soServico' => $sistema->soServico(),
                'temSegredo' => filled($sistema->segredo_da_api),
                'estado' => $estado === [] ? null : [
                    // Só o número (X.Y.Z): o que foi lido antes, com o código do commit, também.
                    'versao' => VersaoDoCodigo::numerica($estado['versao'] ?? null),
                    'servicos' => $estado['servicos'] ?? [],
                    'subsistemas' => $estado['subsistemas'] ?? [],
                    'caracteristicas' => $estado['caracteristicas'] ?? (object) [],
                ],
                'estadoLidoEm' => $sistema->estado_lido_em?->toIso8601String(),
                // O painel do Conectus (as telas que eram do Painel MarkCel).
                'painel' => TelasDoConectus::eOConectus($sistema) ? "/sistemas/{$sistema->id}/painel" : null,
                'liga_em' => $sistema->ligaEm()->pluck('sistemas.id'),
                'ligaEmNomes' => $sistema->ligaEm()->pluck('nome'),
                'podemLigarAqui' => $sistema->podemLigarAqui()->map(fn (Sistema $s) => ['id' => $s->id, 'nome' => $s->nome, 'papeis' => $s->papeis()])->values(),
            ],
            'opcoesDeOndeLigar' => $this->opcoesDeOndeLigar($sistema),
            'modulos' => $sistema->modulos()->get()->map(fn (ModuloDoSistema $m) => [
                'id' => $m->id,
                'chave' => $m->chave,
                'nome' => $m->nome,
                'descricao' => $m->descricao,
                'ordem' => $m->ordem,
                'foraDoSistema' => $m->fora_do_sistema,
                'desligadoEm' => $desligados[$m->chave] ?? 0,
            ]),
            'empresas' => $contratacoes->map(fn (Contratacao $c) => [
                'id' => $c->empresa->id,
                'contratacao' => $c->id,
                'nome' => $c->empresa->nome,
                'codigo' => $c->empresa->codigo,
                'identificador' => $c->identificador,
                'situacaoDaEmpresa' => $c->empresa->situacao->rotulo(),
                'como' => $c->dentroDe ? 'Dentro de '.$c->dentroDe->sistema->nome : 'Contratado',
                'ligado' => $c->ligado,
                'ativacao' => $c->situacao_da_ativacao->value,
                'ativacaoRotulo' => $c->situacao_da_ativacao->rotulo(),
                'demonstracao' => $c->demonstracao,
            ]),
        ]);
    }

    public function update(Request $request, Sistema $sistema): RedirectResponse
    {
        $dados = $this->validar($request, $sistema);
        $this->conferirPapeisEmUso($sistema, $dados);

        $sistema->update(collect($dados)->except('liga_em')->all());
        $mudancas = $sistema->ligaEm()->sync($dados['liga_em']);

        Registros::registrar('sistema.alterado', "Alterou {$sistema->nome}.", $sistema, [
            'campos' => array_keys($sistema->getChanges()),
            'onde_pode_ligar' => array_filter($mudancas),
        ]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Salvo.']);
    }

    /** O endereço e o segredo da API (o segredo em branco mantém o atual; nunca volta à tela). */
    public function salvarConexao(Request $request, Sistema $sistema): RedirectResponse
    {
        $dados = $request->validate([
            'endereco_da_api' => ['nullable', 'url:http,https', 'max:255'],
            'segredo_da_api' => ['nullable', 'string', 'min:16', 'max:255'],
            'pede_administrador' => ['required', 'boolean'],
        ], [], ['endereco_da_api' => 'endereço da API', 'segredo_da_api' => 'segredo da API']);

        $colunas = ['endereco_da_api' => $dados['endereco_da_api'] ?? null, 'pede_administrador' => (bool) $dados['pede_administrador']];

        if (filled($dados['segredo_da_api'] ?? null)) {
            $colunas['segredo_da_api'] = $dados['segredo_da_api'];
        }

        $sistema->update($colunas);
        Registros::registrar('sistema.conexao_alterada', "Alterou a conexão com {$sistema->nome}".(isset($colunas['segredo_da_api']) ? ' (segredo novo)' : '').'.', $sistema, ['endereco' => $sistema->endereco_da_api]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Conexão salva.']);
    }

    /** Testar a conexão: GET estado (guarda o que o sistema informou). */
    public function testarConexao(Sistema $sistema): RedirectResponse
    {
        try {
            $estado = ClienteDoSistema::para($sistema)->get('estado');
        } catch (FalhaNoSistema $e) {
            Registros::registrar('sistema.conexao_falhou', "Testou a conexão com {$sistema->nome}: {$e->getMessage()}", $sistema);

            return back()->with('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        $sistema->update(['estado' => $estado, 'estado_lido_em' => now()]);
        $numero = VersaoDoCodigo::numerica($estado['versao'] ?? null);
        $versao = $numero !== null ? " (versão {$numero})" : '';
        Registros::registrar('sistema.conexao_testada', "Testou a conexão com {$sistema->nome}: respondeu{$versao}.", $sistema);

        return back()->with('toast', ['type' => 'success', 'message' => "{$sistema->nome} respondeu{$versao}."]);
    }

    /**
     * Atualizar do sistema: lê os módulos que o sistema informa (GET estado), acrescenta os novos
     * e atualiza nome e descrição. Nunca apaga: o módulo que o sistema não informou mais fica
     * marcado como "fora do sistema" para a equipe decidir.
     */
    public function atualizarModulos(Sistema $sistema): RedirectResponse
    {
        try {
            $estado = ClienteDoSistema::para($sistema)->get('estado');
        } catch (FalhaNoSistema $e) {
            return back()->with('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        $informados = is_array($estado['modulos'] ?? null) ? $estado['modulos'] : [];
        $chaves = [];
        $novos = 0;
        $ordem = (int) $sistema->modulos()->max('ordem');

        foreach ($informados as $m) {
            $chave = is_array($m) && is_string($m['chave'] ?? null) ? $m['chave'] : null;

            if ($chave === null || ! preg_match('/^[a-z0-9_]{1,60}$/', $chave)) {
                continue;
            }

            $chaves[] = $chave;
            $modulo = ModuloDoSistema::query()->firstOrNew(['sistema_id' => $sistema->id, 'chave' => $chave]);
            $novos += $modulo->exists ? 0 : 1;
            $modulo->fill([
                'nome' => mb_substr(is_string($m['nome'] ?? null) && $m['nome'] !== '' ? $m['nome'] : $chave, 0, 120),
                'descricao' => is_string($m['descricao'] ?? null) ? $m['descricao'] : $modulo->descricao,
                'fora_do_sistema' => false,
                'ordem' => $modulo->exists ? $modulo->ordem : ($ordem += 10),
            ])->save();
        }

        $fora = $sistema->modulos()->whereNotIn('chave', $chaves)->get();
        $sistema->modulos()->whereNotIn('chave', $chaves)->update(['fora_do_sistema' => true]);
        $sistema->update(['estado' => $estado, 'estado_lido_em' => now()]);

        Registros::registrar('sistema.modulos_atualizados', "Atualizou os módulos de {$sistema->nome} pelo sistema: {$novos} novo(s), ".count($chaves).' informado(s), '.$fora->count().' fora do sistema.', $sistema, ['fora' => $fora->pluck('chave')->all()]);

        $aviso = $fora->isNotEmpty()
            ? ' Atenção: '.$fora->pluck('nome')->implode(', ').' não veio do sistema (ficou marcado; nada foi apagado).'
            : '';

        return back()->with('toast', ['type' => $fora->isNotEmpty() ? 'warning' : 'success', 'message' => "Módulos atualizados: {$novos} novo(s).{$aviso}"]);
    }

    public function salvarModulo(Request $request, Sistema $sistema, ?ModuloDoSistema $modulo = null): RedirectResponse
    {
        abort_if($modulo !== null && $modulo->sistema_id !== $sistema->id, 404);

        $dados = $request->validate([
            'chave' => [$modulo ? 'prohibited' : 'required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('modulos_do_sistema', 'chave')->where('sistema_id', $sistema->id)],
            'nome' => ['required', 'string', 'max:120'],
            'descricao' => ['nullable', 'string', 'max:500'],
            'ordem' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], ['chave.regex' => 'Use letras minúsculas sem acento, números e sublinhado (a chave que o sistema usa).', 'chave.prohibited' => 'A chave não muda.']);

        if ($modulo === null) {
            $modulo = $sistema->modulos()->create([...$dados, 'ordem' => $dados['ordem'] ?? ((int) $sistema->modulos()->max('ordem') + 10)]);
            Registros::registrar('sistema.modulo_criado', "Cadastrou o módulo {$modulo->nome} em {$sistema->nome}.", $sistema, ['modulo' => $modulo->chave]);
        } else {
            $modulo->update([...$dados, 'ordem' => $dados['ordem'] ?? $modulo->ordem]);
            Registros::registrar('sistema.modulo_alterado', "Alterou o módulo {$modulo->nome} em {$sistema->nome}.", $sistema, ['modulo' => $modulo->chave]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => 'Módulo salvo.']);
    }

    public function excluirModulo(Sistema $sistema, ModuloDoSistema $modulo): RedirectResponse
    {
        abort_unless($modulo->sistema_id === $sistema->id, 404);

        $nome = $modulo->nome;
        $chave = $modulo->chave;
        $modulo->delete();

        // A chave sai também dos módulos desligados das empresas.
        Contratacao::query()->where('sistema_id', $sistema->id)->whereRaw('jsonb_exists(modulos, ?)', [$chave])->get()
            ->each(function (Contratacao $c) use ($chave) {
                $modulos = $c->modulos;
                unset($modulos[$chave]);
                $c->update(['modulos' => $modulos]);
            });

        Registros::registrar('sistema.modulo_excluido', "Excluiu o módulo {$nome} de {$sistema->nome}.", $sistema, ['modulo' => $chave]);

        return back()->with('toast', ['type' => 'success', 'message' => "Módulo {$nome} excluído."]);
    }

    public function destroy(Sistema $sistema): RedirectResponse
    {
        $empresas = Contratacao::query()->where('sistema_id', $sistema->id)->distinct()->count('empresa_id');

        if ($empresas > 0) {
            throw ValidationException::withMessages(['sistema' => "Não dá para excluir: {$empresas} empresa(s) têm {$sistema->nome}. Tire das empresas antes."]);
        }

        $nome = $sistema->nome;
        $sistema->delete();
        Registros::registrar('sistema.excluido', "Excluiu {$nome} (e os módulos dele).", null, ['codigo' => $sistema->codigo]);

        return to_route('sistemas.index')->with('toast', ['type' => 'success', 'message' => "{$nome} excluído."]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, ?Sistema $sistema = null): array
    {
        $regras = [
            'nome' => ['required', 'string', 'max:80', Rule::unique('sistemas', 'nome')->ignore($sistema)],
            'descricao' => ['nullable', 'string', 'max:1000'],
            'e_sistema' => ['required', 'boolean'],
            'e_subsistema' => ['required', 'boolean'],
            'e_servico' => ['required', 'boolean'],
            'liga_em' => ['array'],
            'liga_em.*' => ['integer', Rule::exists('sistemas', 'id')->where('e_sistema', true)],
        ];

        // O código não muda depois de criado: os sistemas se referem a ele.
        if ($sistema === null) {
            $regras['codigo'] = ['required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9-]*$/', Rule::unique('sistemas', 'codigo')];
        }

        $dados = $request->validate($regras, [
            'codigo.regex' => 'Use só letras minúsculas sem acento, números e hífen.',
            'liga_em.*.exists' => 'Só dá para ligar dentro de um item marcado como Sistema.',
        ], ['e_sistema' => 'Sistema', 'e_subsistema' => 'Subsistema', 'e_servico' => 'Serviço', 'liga_em' => 'onde pode ser ligado']);

        if (! $dados['e_sistema'] && ! $dados['e_subsistema'] && ! $dados['e_servico']) {
            throw ValidationException::withMessages(['e_sistema' => 'Marque pelo menos uma das caixas: Sistema, Subsistema ou Serviço.']);
        }

        $dados['liga_em'] = array_values(array_unique(array_map('intval', $dados['liga_em'] ?? [])));

        // Só Serviço: pode ser ligado em qualquer Sistema (não há onde escolher).
        if (! $dados['e_subsistema']) {
            $dados['liga_em'] = [];
        }

        if ($sistema !== null && in_array($sistema->id, $dados['liga_em'], true)) {
            throw ValidationException::withMessages(['liga_em' => 'Um item não pode ser ligado dentro dele mesmo.']);
        }

        if ($dados['liga_em'] === [] && $dados['e_subsistema']) {
            throw ValidationException::withMessages(['liga_em' => 'Escolha em quais sistemas este Subsistema pode ser ligado.']);
        }

        return $dados;
    }

    /**
     * Não tira um papel nem um lugar de ligação que alguma empresa está usando.
     *
     * @param  array<string, mixed>  $dados
     */
    private function conferirPapeisEmUso(Sistema $sistema, array $dados): void
    {
        $contratado = Contratacao::query()->where('sistema_id', $sistema->id)->whereNull('dentro_de_id')->exists();

        if (! $dados['e_sistema'] && $contratado) {
            throw ValidationException::withMessages(['e_sistema' => 'Há empresas que contrataram como Sistema: tire das empresas antes de desmarcar.']);
        }

        $dentroDe = Contratacao::query()->where('contratacoes.sistema_id', $sistema->id)->whereNotNull('contratacoes.dentro_de_id')
            ->join('contratacoes as pai', 'pai.id', '=', 'contratacoes.dentro_de_id')->distinct()->pluck('pai.sistema_id')->all();

        if ($dentroDe !== [] && ! $dados['e_subsistema'] && ! $dados['e_servico']) {
            throw ValidationException::withMessages(['e_subsistema' => 'Há empresas com este item ligado dentro de um sistema: tire das empresas antes de desmarcar.']);
        }

        // O Subsistema só roda onde diz; o Serviço roda em qualquer Sistema.
        if ($dados['e_subsistema']) {
            $tirados = array_diff($dentroDe, $dados['liga_em']);

            if ($tirados !== []) {
                $nomes = Sistema::query()->whereIn('id', $tirados)->pluck('nome')->implode(', ');
                throw ValidationException::withMessages(['liga_em' => "Há empresas com este item ligado dentro de {$nomes}: tire das empresas antes."]);
            }
        }
    }

    /**
     * @return list<array{id: int, nome: string}>
     */
    private function opcoesDeOndeLigar(?Sistema $sistema = null): array
    {
        $opcoes = Sistema::query()->where('e_sistema', true)
            ->when($sistema, fn ($q) => $q->whereKeyNot($sistema->id))
            ->orderBy('nome')->get(['id', 'nome'])
            ->map(fn (Sistema $s) => ['id' => $s->id, 'nome' => $s->nome])->all();

        return array_values($opcoes);
    }
}
