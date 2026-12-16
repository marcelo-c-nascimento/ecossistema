<?php

namespace App\Http\Controllers;

use App\Enums\SituacaoDaEmpresa;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\GrupoDeEmpresas;
use App\Models\Registro;
use App\Models\Sistema;
use App\Support\Integracao\Provisionamento;
use App\Support\Registros\Registros;
use App\Support\Telas\ContratacaoNaTela;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Empresas clientes da MarkCel: o código (gerado pelo Ecossistema, de 4 dígitos, nunca muda), os
 * dados cadastrais, o grupo e a situação. Dentro da empresa: os sistemas contratados e, em cada
 * um, os subsistemas e serviços, com o identificador, os módulos, a demonstração e a ativação
 * (ContratacoesController).
 */
class EmpresasController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('empresas/Index', [
            'empresas' => Empresa::query()->with(['grupo:id,nome', 'contratacoes' => fn ($q) => $q->whereNull('dentro_de_id')->with('sistema:id,nome')])
                ->orderBy('nome')->get()->map(fn (Empresa $e) => [
                    'id' => $e->id,
                    'nome' => $e->nome,
                    'codigo' => $e->codigo,
                    'cidade' => $e->cidade !== null ? trim($e->cidade.($e->uf ? " / {$e->uf}" : '')) : null,
                    'grupo' => $e->grupo?->nome,
                    'situacao' => $e->situacao->value,
                    'sistemas' => $e->contratacoes->sortBy('sistema.nome')->map(fn (Contratacao $c) => [
                        'nome' => $c->sistema->nome,
                        'ligado' => $c->ligado,
                        'situacao' => $c->situacao_da_ativacao->value,
                        'situacaoRotulo' => $c->situacao_da_ativacao->rotulo(),
                    ])->values(),
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('empresas/Form', [
            'grupos' => GrupoDeEmpresas::query()->orderBy('nome')->pluck('nome'),
            'proximoCodigo' => Empresa::proximoCodigo(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validar($request);
        $empresa = Empresa::criarComCodigo($this->colunas($dados));

        Registros::registrar('empresa.criada', "Cadastrou a empresa {$empresa->nome} (código {$empresa->codigo}).", $empresa, ['codigo' => $empresa->codigo]);

        return to_route('empresas.show', ['empresa' => $empresa, 'aba' => 'sistemas'])
            ->with('toast', ['type' => 'success', 'message' => "Empresa cadastrada com o código {$empresa->codigo}. Agora escolha os sistemas dela."]);
    }

    public function show(Request $request, Empresa $empresa): Response
    {
        $empresa->load(['grupo:id,nome']);
        $contratacoes = Contratacao::query()->with(['sistema.modulos', 'empresa', 'dentroDe.sistema', 'ultimaAtivacao'])->where('empresa_id', $empresa->id)->get();
        $principais = $contratacoes->whereNull('dentro_de_id')->sortBy(fn (Contratacao $c) => $c->sistema->nome)->values();

        return Inertia::render('empresas/Show', [
            'aba' => in_array($request->query('aba'), ['dados', 'sistemas', 'registros'], true) ? $request->query('aba') : 'sistemas',
            'empresa' => [
                ...$empresa->only(['id', 'codigo', 'nome', 'razao_social', 'documento', 'email', 'telefone', 'cidade', 'uf', 'observacoes', 'motivo_da_suspensao']),
                'situacao' => $empresa->situacao->value,
                'suspensa_em' => $empresa->suspensa_em?->toIso8601String(),
                'grupo' => $empresa->grupo?->nome,
            ],
            'sistemas' => $principais->map(fn (Contratacao $c) => [
                ...ContratacaoNaTela::montar($c),
                'sistema' => ContratacaoNaTela::sistema($c->sistema),
                'dentro' => $c->sistema->podemLigarAqui()->load('modulos')->map(function (Sistema $s) use ($contratacoes, $c) {
                    $dentro = $contratacoes->first(fn (Contratacao $x) => $x->dentro_de_id === $c->id && $x->sistema_id === $s->id);

                    return [
                        'sistema' => ContratacaoNaTela::sistema($s),
                        'tipo' => $s->e_subsistema ? 'subsistema' : 'servico',
                        'contratacao' => $dentro ? ContratacaoNaTela::montar($dentro) : null,
                    ];
                })->values(),
            ]),
            'sistemasParaContratar' => Sistema::query()->where('e_sistema', true)
                ->whereNotIn('id', $principais->pluck('sistema_id'))->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Sistema $s) => ['id' => $s->id, 'nome' => $s->nome]),
            'registros' => Registro::query()->where('alvo_tipo', 'Empresa')->where('alvo_id', $empresa->id)->latest('id')->limit(50)->get()
                ->map(fn (Registro $r) => RegistrosController::linha($r)),
            'grupos' => GrupoDeEmpresas::query()->orderBy('nome')->pluck('nome'),
        ]);
    }

    public function update(Request $request, Empresa $empresa): RedirectResponse
    {
        $dados = $this->validar($request);
        $empresa->update($this->colunas($dados));

        Registros::registrar('empresa.alterada', "Alterou os dados da empresa {$empresa->nome}.", $empresa, ['campos' => array_keys($empresa->getChanges())]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Empresa salva.']);
    }

    public function suspender(Request $request, Empresa $empresa): RedirectResponse
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:255']], [], ['motivo' => 'motivo']);

        $empresa->update(['situacao' => SituacaoDaEmpresa::Suspensa, 'suspensa_em' => now(), 'motivo_da_suspensao' => $dados['motivo']]);
        Registros::registrar('empresa.suspensa', "Suspendeu a empresa {$empresa->nome}: {$dados['motivo']}", $empresa);

        return $this->comResultados(Provisionamento::enviarSituacao($empresa, 'suspensão'), 'Empresa suspensa.');
    }

    public function reativar(Empresa $empresa): RedirectResponse
    {
        $empresa->update(['situacao' => SituacaoDaEmpresa::Ativa, 'suspensa_em' => null, 'motivo_da_suspensao' => null]);
        Registros::registrar('empresa.reativada', "Reativou a empresa {$empresa->nome}.", $empresa);

        return $this->comResultados(Provisionamento::enviarSituacao($empresa, 'reativação'), 'Empresa reativada.');
    }

    public function destroy(Empresa $empresa): RedirectResponse
    {
        if (Contratacao::query()->where('empresa_id', $empresa->id)->where('situacao_da_ativacao', 'ativada')->exists()) {
            throw ValidationException::withMessages(['empresa' => 'A empresa tem sistemas ativados: suspenda em vez de excluir (os dados nos sistemas ficam).']);
        }

        $empresa->delete();
        Registros::registrar('empresa.excluida', "Excluiu a empresa {$empresa->nome} (código {$empresa->codigo}), com os sistemas dela no Ecossistema.", null, ['codigo' => $empresa->codigo]);

        return to_route('empresas.index')->with('toast', ['type' => 'success', 'message' => 'Empresa excluída.']);
    }

    /**
     * O resultado do envio a cada sistema: na tela (o aviso e a lista por sistema).
     *
     * @param  list<array{ok: bool, sistema: string, mensagem: string}>  $resultados
     */
    private function comResultados(array $resultados, string $texto): RedirectResponse
    {
        $falhas = array_filter($resultados, fn (array $r) => ! $r['ok']);
        $sufixo = match (true) {
            $resultados === [] => ' Nenhum sistema ativado para avisar.',
            $falhas === [] => ' Os sistemas ativados receberam.',
            default => ' Alguns sistemas não receberam: veja a lista.',
        };

        return back()
            ->with('toast', ['type' => $falhas === [] ? 'success' : 'warning', 'message' => $texto.$sufixo])
            ->with('resultados', $resultados);
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request): array
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'razao_social' => ['nullable', 'string', 'max:160'],
            'documento' => ['nullable', 'string', 'max:20', 'regex:/^[0-9.\/-]+$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'telefone' => ['nullable', 'string', 'max:20'],
            'cidade' => ['nullable', 'string', 'max:80'],
            'uf' => ['nullable', 'string', 'size:2', 'alpha'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'grupo' => ['nullable', 'string', 'max:120'],
        ], [
            'documento.regex' => 'Use só números, ponto, barra e hífen.',
        ], ['documento' => 'CNPJ ou CPF']);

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
            ...array_diff_key($dados, array_flip(['grupo'])),
            // O grupo é digitado: um nome novo cria o grupo (empresas do mesmo dono).
            'grupo_id' => $grupo !== '' ? GrupoDeEmpresas::query()->firstOrCreate(['nome' => $grupo])->id : null,
        ];
    }
}
