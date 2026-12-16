<?php

namespace App\Http\Controllers;

use App\Enums\EspecieDoItem;
use App\Models\Contratacao;
use App\Models\ItemConfiguravel;
use App\Models\Sistema;
use App\Support\Registros\Registros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sistemas: o cadastro único. Cada item é Sistema, Subsistema e/ou Serviço, diz em quais
 * sistemas pode ser ligado e declara os itens configuráveis dele. A tela mostra as empresas que
 * o têm.
 */
class SistemasController extends Controller
{
    public function index(): Response
    {
        $empresas = Contratacao::query()->where('ligado', true)
            ->selectRaw('sistema_id, count(distinct empresa_id) as total')->groupBy('sistema_id')->pluck('total', 'sistema_id');

        return Inertia::render('sistemas/Index', [
            'sistemas' => Sistema::query()->with('ligaEm:id,nome')->withCount('itens')->orderBy('nome')->get()
                ->map(fn (Sistema $s) => [
                    'id' => $s->id,
                    'nome' => $s->nome,
                    'codigo' => $s->codigo,
                    'papeis' => $s->papeis(),
                    'ligaEm' => $s->ligaEm->pluck('nome'),
                    'itens' => $s->itens_count,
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

        return to_route('sistemas.show', $sistema)->with('toast', ['type' => 'success', 'message' => 'Cadastrado. Declare os itens configuráveis, se houver.']);
    }

    public function show(Sistema $sistema): Response
    {
        $contratacoes = Contratacao::query()->with(['empresa.tipo:id,nome', 'dentroDe.sistema:id,nome'])
            ->where('sistema_id', $sistema->id)->get()->sortBy(fn (Contratacao $c) => mb_strtolower($c->empresa->nome))->values();

        return Inertia::render('sistemas/Show', [
            'sistema' => [
                ...$sistema->only(['id', 'nome', 'codigo', 'descricao', 'e_sistema', 'e_subsistema', 'e_servico']),
                'papeis' => $sistema->papeis(),
                'liga_em' => $sistema->ligaEm()->pluck('sistemas.id'),
                'ligaEmNomes' => $sistema->ligaEm()->pluck('nome'),
                'podemLigarAqui' => $sistema->podemLigarAqui()->get(['sistemas.id', 'nome'])->map(fn (Sistema $s) => ['id' => $s->id, 'nome' => $s->nome, 'papeis' => $s->papeis()]),
            ],
            'opcoesDeOndeLigar' => $this->opcoesDeOndeLigar($sistema),
            'itens' => $sistema->itens()->withCount('valores')->get()->map(fn (ItemConfiguravel $i) => [...$i->paraATela(), 'valores' => $i->valores_count]),
            'especies' => array_map(fn (EspecieDoItem $e) => ['valor' => $e->value, 'rotulo' => $e->rotulo()], EspecieDoItem::cases()),
            'empresas' => $contratacoes->map(fn (Contratacao $c) => [
                'id' => $c->empresa->id,
                'nome' => $c->empresa->nome,
                'codigo' => $c->empresa->codigo,
                'tipo' => $c->empresa->tipo->nome,
                'situacao' => $c->empresa->situacao->rotulo(),
                'como' => $c->dentroDe ? 'Dentro de '.$c->dentroDe->sistema->nome : 'Contratado',
                'ligado' => $c->ligado,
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

    public function destroy(Sistema $sistema): RedirectResponse
    {
        $empresas = Contratacao::query()->where('sistema_id', $sistema->id)->distinct()->count('empresa_id');

        if ($empresas > 0) {
            throw ValidationException::withMessages(['sistema' => "Não dá para excluir: {$empresas} empresa(s) têm {$sistema->nome}. Tire das empresas antes."]);
        }

        $nome = $sistema->nome;
        $sistema->delete();
        Registros::registrar('sistema.excluido', "Excluiu {$nome} (e os itens configuráveis dele).", null, ['codigo' => $sistema->codigo]);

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

        if ($sistema !== null && in_array($sistema->id, $dados['liga_em'], true)) {
            throw ValidationException::withMessages(['liga_em' => 'Um item não pode ser ligado dentro dele mesmo.']);
        }

        if ($dados['liga_em'] !== [] && ! $dados['e_subsistema'] && ! $dados['e_servico']) {
            throw ValidationException::withMessages(['liga_em' => 'Só Subsistema ou Serviço é ligado dentro de outro sistema.']);
        }

        if ($dados['liga_em'] === [] && ($dados['e_subsistema'] || $dados['e_servico'])) {
            throw ValidationException::withMessages(['liga_em' => 'Escolha em quais sistemas este Subsistema ou Serviço pode ser ligado.']);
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

        $tirados = array_diff($dentroDe, $dados['liga_em']);

        if ($tirados !== []) {
            $nomes = Sistema::query()->whereIn('id', $tirados)->pluck('nome')->implode(', ');
            throw ValidationException::withMessages(['liga_em' => "Há empresas com este item ligado dentro de {$nomes}: tire das empresas antes."]);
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
