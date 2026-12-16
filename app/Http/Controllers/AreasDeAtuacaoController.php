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

/** As áreas de atuação de um tipo de empresa (cadastráveis). Cada área pode sobrepor itens do tipo. */
class AreasDeAtuacaoController extends Controller
{
    public function store(Request $request, TipoDeEmpresa $tipo): RedirectResponse
    {
        $area = $tipo->areas()->create($this->validar($request, $tipo));
        Registros::registrar('area.criada', "Cadastrou a área de atuação {$area->nome} no tipo {$tipo->nome}.", $area);

        return back()->with('toast', ['type' => 'success', 'message' => 'Área cadastrada.']);
    }

    public function show(TipoDeEmpresa $tipo, AreaDeAtuacao $area): Response
    {
        abort_unless($area->tipo_de_empresa_id === $tipo->id, 404);

        return Inertia::render('tipos/Area', [
            'tipo' => $tipo->only(['id', 'nome']),
            'area' => $area->only(['id', 'nome', 'descricao']),
            'configuracao' => Configuracao::daArea($area),
            'empresas' => $area->empresas()->orderBy('nome')->get(['empresas.id', 'nome', 'codigo'])
                ->map(fn (Empresa $e) => ['id' => $e->id, 'nome' => $e->nome, 'codigo' => $e->codigo]),
        ]);
    }

    public function update(Request $request, TipoDeEmpresa $tipo, AreaDeAtuacao $area): RedirectResponse
    {
        abort_unless($area->tipo_de_empresa_id === $tipo->id, 404);
        $area->update($this->validar($request, $tipo, $area));
        Registros::registrar('area.alterada', "Alterou a área de atuação {$area->nome} do tipo {$tipo->nome}.", $area, ['campos' => array_keys($area->getChanges())]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Área salva.']);
    }

    public function destroy(TipoDeEmpresa $tipo, AreaDeAtuacao $area): RedirectResponse
    {
        abort_unless($area->tipo_de_empresa_id === $tipo->id, 404);
        $empresas = $area->empresas()->count();

        if ($empresas > 0) {
            throw ValidationException::withMessages(['area' => "Não dá para excluir: {$empresas} empresa(s) escolheram esta área. Tire a área delas antes."]);
        }

        $area->delete();
        Registros::registrar('area.excluida', "Excluiu a área de atuação {$area->nome} do tipo {$tipo->nome}.", null);

        return to_route('tipos.show', $tipo)->with('toast', ['type' => 'success', 'message' => 'Área excluída.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, TipoDeEmpresa $tipo, ?AreaDeAtuacao $area = null): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:80', Rule::unique('areas_de_atuacao', 'nome')->where('tipo_de_empresa_id', $tipo->id)->ignore($area)],
            'descricao' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
