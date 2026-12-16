<?php

namespace App\Http\Controllers;

use App\Enums\SituacaoDaEmpresa;
use App\Models\AreaDeAtuacao;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\GrupoDeEmpresas;
use App\Models\Registro;
use App\Models\Sistema;
use App\Models\TipoDeEmpresa;
use App\Support\Configuracao\Configuracao;
use App\Support\Registros\Registros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Empresas clientes da MarkCel: código único para todos os sistemas, dados cadastrais, tipo,
 * áreas de atuação, grupo e situação. Dentro da empresa: os sistemas contratados e, em cada um,
 * os subsistemas e serviços ligados ou desligados (ContratacoesController).
 */
class EmpresasController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('empresas/Index', [
            'empresas' => Empresa::query()->with(['tipo:id,nome', 'grupo:id,nome', 'contratacoes' => fn ($q) => $q->whereNull('dentro_de_id')->with('sistema:id,nome')])
                ->orderBy('nome')->get()->map(fn (Empresa $e) => [
                    'id' => $e->id,
                    'nome' => $e->nome,
                    'codigo' => $e->codigo,
                    'tipo' => $e->tipo->nome,
                    'grupo' => $e->grupo?->nome,
                    'situacao' => $e->situacao->value,
                    'sistemas' => $e->contratacoes->sortBy('sistema.nome')->map(fn (Contratacao $c) => ['nome' => $c->sistema->nome, 'ligado' => $c->ligado])->values(),
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('empresas/Form', [...$this->opcoes()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validar($request);

        $empresa = DB::transaction(function () use ($dados) {
            $empresa = Empresa::query()->create($this->colunas($dados));
            $this->salvarAreas($empresa, $dados);

            return $empresa;
        });

        Registros::registrar('empresa.criada', "Cadastrou a empresa {$empresa->nome} (código {$empresa->codigo}).", $empresa, ['codigo' => $empresa->codigo]);

        return to_route('empresas.show', ['empresa' => $empresa, 'aba' => 'sistemas'])
            ->with('toast', ['type' => 'success', 'message' => 'Empresa cadastrada. Agora escolha os sistemas dela.']);
    }

    public function show(Request $request, Empresa $empresa): Response
    {
        $empresa->load(['tipo:id,nome', 'grupo:id,nome', 'areas:id,nome']);
        $contratacoes = Contratacao::query()->with('sistema')->where('empresa_id', $empresa->id)->get();
        $principais = $contratacoes->whereNull('dentro_de_id')->sortBy(fn (Contratacao $c) => $c->sistema->nome)->values();

        return Inertia::render('empresas/Show', [
            'aba' => in_array($request->query('aba'), ['dados', 'sistemas', 'configuracao', 'registros'], true) ? $request->query('aba') : 'sistemas',
            'empresa' => [
                ...$empresa->only(['id', 'codigo', 'nome', 'razao_social', 'documento', 'email', 'telefone', 'cidade', 'uf', 'observacoes', 'tipo_de_empresa_id', 'motivo_da_suspensao']),
                'situacao' => $empresa->situacao->value,
                'suspensa_em' => $empresa->suspensa_em?->toIso8601String(),
                'tipo' => $empresa->tipo->nome,
                'grupo' => $empresa->grupo?->nome,
                'areas' => $empresa->areas->pluck('id'),
                'area_principal_id' => $empresa->areas->first(fn (AreaDeAtuacao $a) => (bool) $a->getAttribute('pivot')?->principal)?->id,
                'areasNomes' => $empresa->areas->pluck('nome'),
            ],
            'sistemas' => $principais->map(fn (Contratacao $c) => [
                'id' => $c->id,
                'sistema' => ['id' => $c->sistema->id, 'nome' => $c->sistema->nome, 'papeis' => $c->sistema->papeis()],
                'ligado' => $c->ligado,
                'mudouEm' => $c->mudou_em?->toIso8601String(),
                'dentro' => $c->sistema->podemLigarAqui()->get()->map(function (Sistema $s) use ($contratacoes, $c) {
                    $dentro = $contratacoes->first(fn (Contratacao $x) => $x->dentro_de_id === $c->id && $x->sistema_id === $s->id);

                    return ['id' => $s->id, 'nome' => $s->nome, 'papeis' => $s->papeis(), 'ligado' => (bool) $dentro?->ligado, 'mudouEm' => $dentro?->mudou_em?->toIso8601String()];
                }),
            ]),
            'sistemasParaContratar' => Sistema::query()->where('e_sistema', true)
                ->whereNotIn('id', $principais->pluck('sistema_id'))->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Sistema $s) => ['id' => $s->id, 'nome' => $s->nome]),
            'configuracao' => Configuracao::daEmpresa($empresa),
            'registros' => Registro::query()->where('alvo_tipo', 'Empresa')->where('alvo_id', $empresa->id)->latest('id')->limit(30)->get()
                ->map(fn (Registro $r) => RegistrosController::linha($r)),
            ...$this->opcoes(),
        ]);
    }

    public function update(Request $request, Empresa $empresa): RedirectResponse
    {
        $dados = $this->validar($request, $empresa);

        DB::transaction(function () use ($empresa, $dados) {
            $empresa->update($this->colunas($dados));
            $this->salvarAreas($empresa, $dados);
        });

        Registros::registrar('empresa.alterada', "Alterou os dados da empresa {$empresa->nome}.", $empresa, ['campos' => array_keys($empresa->getChanges())]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Empresa salva.']);
    }

    public function suspender(Request $request, Empresa $empresa): RedirectResponse
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:255']], [], ['motivo' => 'motivo']);

        $empresa->update(['situacao' => SituacaoDaEmpresa::Suspensa, 'suspensa_em' => now(), 'motivo_da_suspensao' => $dados['motivo']]);
        Registros::registrar('empresa.suspensa', "Suspendeu a empresa {$empresa->nome}: {$dados['motivo']}", $empresa);

        return back()->with('toast', ['type' => 'success', 'message' => 'Empresa suspensa (só registrado aqui nesta etapa).']);
    }

    public function reativar(Empresa $empresa): RedirectResponse
    {
        $empresa->update(['situacao' => SituacaoDaEmpresa::Ativa, 'suspensa_em' => null, 'motivo_da_suspensao' => null]);
        Registros::registrar('empresa.reativada', "Reativou a empresa {$empresa->nome}.", $empresa);

        return back()->with('toast', ['type' => 'success', 'message' => 'Empresa reativada.']);
    }

    public function destroy(Empresa $empresa): RedirectResponse
    {
        $empresa->delete();
        Registros::registrar('empresa.excluida', "Excluiu a empresa {$empresa->nome} (código {$empresa->codigo}), com os sistemas e a configuração dela.", null, ['codigo' => $empresa->codigo]);

        return to_route('empresas.index')->with('toast', ['type' => 'success', 'message' => 'Empresa excluída.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, ?Empresa $empresa = null): array
    {
        $regras = [
            'nome' => ['required', 'string', 'max:120'],
            'razao_social' => ['nullable', 'string', 'max:160'],
            'documento' => ['nullable', 'string', 'max:20', 'regex:/^[0-9.\/-]+$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'telefone' => ['nullable', 'string', 'max:20'],
            'cidade' => ['nullable', 'string', 'max:80'],
            'uf' => ['nullable', 'string', 'size:2', 'alpha'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'tipo_de_empresa_id' => ['required', 'integer', Rule::exists('tipos_de_empresa', 'id')],
            'areas' => ['array'],
            'areas.*' => ['integer', 'distinct'],
            'area_principal_id' => ['nullable', 'integer'],
            'grupo' => ['nullable', 'string', 'max:120'],
        ];

        // O código não muda depois de criado: é o identificador em todos os sistemas.
        if ($empresa === null) {
            $regras['codigo'] = ['required', 'string', 'min:2', 'max:40', 'regex:/^[a-z0-9][a-z0-9-]*$/', Rule::unique('empresas', 'codigo')];
        }

        $dados = $request->validate($regras, [
            'codigo.regex' => 'Use só letras minúsculas sem acento, números e hífen (ex.: o identificador curto que a empresa já usa).',
            'documento.regex' => 'Use só números, ponto, barra e hífen.',
        ], ['tipo_de_empresa_id' => 'tipo de empresa', 'documento' => 'CNPJ ou CPF', 'area_principal_id' => 'área principal']);

        $areas = array_map('intval', $dados['areas'] ?? []);
        $doTipo = AreaDeAtuacao::query()->where('tipo_de_empresa_id', $dados['tipo_de_empresa_id'])->whereIn('id', $areas)->count();

        if ($doTipo !== count($areas)) {
            throw ValidationException::withMessages(['areas' => 'Escolha só áreas de atuação do tipo de empresa escolhido.']);
        }

        $principal = $dados['area_principal_id'] ?? null;

        if ($principal !== null && ! in_array((int) $principal, $areas, true)) {
            throw ValidationException::withMessages(['area_principal_id' => 'A área principal tem de estar entre as áreas escolhidas.']);
        }

        $dados['areas'] = $areas;
        $dados['area_principal_id'] = $principal !== null ? (int) $principal : ($areas[0] ?? null);
        $dados['uf'] = isset($dados['uf']) ? Str::upper($dados['uf']) : null;

        return $dados;
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function colunas(array $dados): array
    {
        $grupo = trim((string) ($dados['grupo'] ?? ''));

        return [
            ...array_diff_key($dados, array_flip(['areas', 'area_principal_id', 'grupo'])),
            // O grupo é digitado: um nome novo cria o grupo (empresas do mesmo dono).
            'grupo_id' => $grupo !== '' ? GrupoDeEmpresas::query()->firstOrCreate(['nome' => $grupo])->id : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function salvarAreas(Empresa $empresa, array $dados): void
    {
        /** @var list<int> $areas */
        $areas = $dados['areas'];
        $escolhidas = [];

        foreach ($areas as $id) {
            $escolhidas[$id] = ['principal' => $id === $dados['area_principal_id']];
        }

        $empresa->areas()->sync($escolhidas);
    }

    /**
     * @return array<string, mixed>
     */
    private function opcoes(): array
    {
        return [
            'tipos' => TipoDeEmpresa::query()->with('areas:id,tipo_de_empresa_id,nome')->orderBy('nome')->get()
                ->map(fn (TipoDeEmpresa $t) => ['id' => $t->id, 'nome' => $t->nome, 'areas' => $t->areas->map(fn (AreaDeAtuacao $a) => ['id' => $a->id, 'nome' => $a->nome])]),
            'grupos' => GrupoDeEmpresas::query()->orderBy('nome')->pluck('nome'),
        ];
    }
}
