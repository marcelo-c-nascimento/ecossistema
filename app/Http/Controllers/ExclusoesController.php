<?php

namespace App\Http\Controllers;

use App\Jobs\ExecutarExclusao;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\Exclusao;
use App\Models\Usuario;
use App\Support\Integracao\Exclusor;
use App\Support\Integracao\FalhaNoSistema;
use App\Support\Registros\Registros;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Excluir a empresa (ou tirar um sistema ativado dela) de verdade, em cada sistema: a prévia do
 * que será apagado em cada um, a confirmação (digitar EXCLUIR e o código da empresa), os passos
 * ao vivo e o "Tentar de novo". Só o papel Administrador (portão "administrar", no servidor).
 */
class ExclusoesController extends Controller
{
    /** GET empresas/{empresa}/exclusao[?contratacao=id]: o que será apagado em cada sistema. */
    public function previa(Request $request, Empresa $empresa): JsonResponse
    {
        Gate::authorize('administrar');
        $alvo = $this->alvo($request, $empresa);

        return response()->json([
            'empresa' => ['nome' => $empresa->nome, 'codigo' => $empresa->codigo],
            'alvo' => $alvo !== null ? Exclusor::nome($alvo->loadMissing(['sistema', 'dentroDe.sistema'])) : null,
            ...Exclusor::previa($empresa, $alvo),
        ]);
    }

    /** POST empresas/{empresa}/exclusao: confirma e começa (roda depois da resposta). */
    public function store(Request $request, Empresa $empresa, Exclusor $exclusor): RedirectResponse
    {
        Gate::authorize('administrar');
        $alvo = $this->alvo($request, $empresa);
        $dados = $request->validate([
            'palavra' => ['required', 'string'],
            'codigo' => ['required', 'string'],
        ], [], ['palavra' => 'confirmação', 'codigo' => 'código da empresa']);

        if (trim($dados['palavra']) !== 'EXCLUIR') {
            throw ValidationException::withMessages(['palavra' => 'Digite EXCLUIR, em letras maiúsculas.']);
        }

        if (trim($dados['codigo']) !== $empresa->codigo) {
            throw ValidationException::withMessages(['codigo' => "Digite o código da empresa ({$empresa->codigo})."]);
        }

        $usuario = Auth::user() instanceof Usuario ? Auth::user() : null;

        try {
            $exclusao = Exclusor::preparar($empresa, $alvo, $usuario);
        } catch (FalhaNoSistema $e) {
            throw ValidationException::withMessages(['exclusao' => $e->getMessage()]);
        }

        Registros::registrar('exclusao.confirmada', "Confirmou: {$exclusao->descricao}.", $empresa, ['exclusao' => $exclusao->id]);

        // Nada ativado: nenhum sistema é chamado; sai do Ecossistema na hora.
        if ($exclusao->passos === []) {
            $exclusor->executar($exclusao);

            return $alvo === null
                ? to_route('empresas.index')->with('toast', ['type' => 'success', 'message' => 'Empresa excluída.'])
                : back()->with('toast', ['type' => 'success', 'message' => 'Retirado da empresa.']);
        }

        ExecutarExclusao::dispatchAfterResponse($exclusao->id);

        return back()->with('toast', ['type' => 'success', 'message' => 'Excluindo: acompanhe os passos.']);
    }

    /** GET exclusoes/{exclusao}: os passos (a tela acompanha). */
    public function show(Exclusao $exclusao): JsonResponse
    {
        return response()->json($exclusao->paraATela());
    }

    /** POST exclusoes/{exclusao}/tentar-de-novo: continua do passo que parou. */
    public function tentarDeNovo(Exclusao $exclusao): RedirectResponse
    {
        Gate::authorize('administrar');

        if (! $exclusao->podeTentarDeNovo() || $exclusao->empresa_id === null) {
            throw ValidationException::withMessages(['exclusao' => 'Só dá para tentar de novo uma exclusão que parou.']);
        }

        Exclusor::recomecar($exclusao);
        Registros::registrar('exclusao.tentar_de_novo', "Tentou de novo: {$exclusao->descricao}.", $exclusao->empresa, ['exclusao' => $exclusao->id]);
        ExecutarExclusao::dispatchAfterResponse($exclusao->id);

        return back()->with('toast', ['type' => 'success', 'message' => 'Continuando a exclusão do passo que parou.']);
    }

    private function alvo(Request $request, Empresa $empresa): ?Contratacao
    {
        $id = $request->input('contratacao');

        if ($id === null || $id === '') {
            return null;
        }

        $alvo = Contratacao::query()->whereKey((int) $id)->first();
        abort_unless($alvo !== null && $alvo->empresa_id === $empresa->id, 404);

        return $alvo;
    }
}
