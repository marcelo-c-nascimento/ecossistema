<?php

namespace App\Http\Controllers;

use App\Models\AreaDeAtuacao;
use App\Models\Empresa;
use App\Models\TipoDeEmpresa;
use App\Support\Configuracao\Configuracao;
use App\Support\Registros\Registros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tipos de empresa: cadastro livre (nada fixo no código). Cada tipo tem áreas de atuação e
 * preenche os itens que os sistemas declaram.
 */
class TiposDeEmpresaController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('tipos/Index', [
            'tipos' => TipoDeEmpresa::query()->withCount(['areas', 'empresas', 'valores'])->orderBy('nome')->get()
                ->map(fn (TipoDeEmpresa $t) => [
                    'id' => $t->id,
                    'nome' => $t->nome,
                    'codigo' => $t->codigo,
                    'descricao' => $t->descricao,
                    'areas' => $t->areas_count,
                    'empresas' => $t->empresas_count,
                    'preenchidos' => $t->valores_count,
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('tipos/Form');
    }

    public function store(Request $request): RedirectResponse
    {
        $tipo = TipoDeEmpresa::query()->create($this->validar($request));
        Registros::registrar('tipo.criado', "Cadastrou o tipo de empresa {$tipo->nome}.", $tipo, ['codigo' => $tipo->codigo]);

        return to_route('tipos.show', $tipo)->with('toast', ['type' => 'success', 'message' => 'Tipo cadastrado. Cadastre as áreas de atuação e preencha a configuração.']);
    }

    public function show(TipoDeEmpresa $tipo): Response
    {
        return Inertia::render('tipos/Show', [
            'tipo' => $tipo->only(['id', 'nome', 'codigo', 'descricao']),
            'areas' => $tipo->areas()->withCount(['empresas', 'valores'])->get()->map(fn (AreaDeAtuacao $a) => [
                'id' => $a->id,
                'nome' => $a->nome,
                'descricao' => $a->descricao,
                'empresas' => $a->empresas_count,
                'sobrepostos' => $a->valores_count,
            ]),
            'configuracao' => Configuracao::doTipo($tipo),
            'empresas' => $tipo->empresas()->orderBy('nome')->get(['id', 'nome', 'codigo', 'situacao'])
                ->map(fn (Empresa $e) => ['id' => $e->id, 'nome' => $e->nome, 'codigo' => $e->codigo, 'situacao' => $e->situacao->rotulo()]),
        ]);
    }

    public function update(Request $request, TipoDeEmpresa $tipo): RedirectResponse
    {
        $tipo->update($this->validar($request, $tipo));
        Registros::registrar('tipo.alterado', "Alterou o tipo de empresa {$tipo->nome}.", $tipo, ['campos' => array_keys($tipo->getChanges())]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Tipo salvo.']);
    }

    public function destroy(TipoDeEmpresa $tipo): RedirectResponse
    {
        $empresas = $tipo->empresas()->count();

        if ($empresas > 0) {
            throw ValidationException::withMessages(['tipo' => "Não dá para excluir: {$empresas} empresa(s) são deste tipo. Troque o tipo delas antes."]);
        }

        $tipo->delete();
        Registros::registrar('tipo.excluido', "Excluiu o tipo de empresa {$tipo->nome} (com as áreas e a configuração dele).", null, ['codigo' => $tipo->codigo]);

        return to_route('tipos.index')->with('toast', ['type' => 'success', 'message' => 'Tipo excluído.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, ?TipoDeEmpresa $tipo = null): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:80', Rule::unique('tipos_de_empresa', 'nome')->ignore($tipo)],
            'codigo' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9-]*$/', Rule::unique('tipos_de_empresa', 'codigo')->ignore($tipo)],
            'descricao' => ['nullable', 'string', 'max:1000'],
        ], ['codigo.regex' => 'Use só letras minúsculas sem acento, números e hífen.']);
    }
}
