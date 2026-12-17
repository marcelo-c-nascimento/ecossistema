<?php

namespace App\Http\Controllers;

use App\Jobs\ExecutarConversao;
use App\Models\Contratacao;
use App\Models\ConversaoDeDemonstracao;
use App\Models\Empresa;
use App\Models\Usuario;
use App\Support\Integracao\Conversor;
use App\Support\Registros\Registros;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Converter em demonstração e tirar da demonstração um sistema contratado já ativado (ou ligado
 * do jeito antigo), com os subsistemas dentro dele: a prévia (o que muda e, ao tirar zerando, o que
 * cada sistema apaga), a confirmação em dois passos (a palavra e o código da empresa; depois a
 * reconfirmação na tela), os passos ao vivo e o "Tentar de novo". Só o papel Administrador.
 */
class DemonstracoesController extends Controller
{
    /** As palavras da confirmação: converter; tirar mantendo; tirar zerando. */
    private const PALAVRAS = ['converter' => 'DEMONSTRAÇÃO', 'manter' => 'REAL', 'zerar' => 'ZERAR'];

    /** GET empresas/{empresa}/sistemas/{contratacao}/demonstracao?sentido=converter|tirar */
    public function previa(Request $request, Empresa $empresa, Contratacao $contratacao): JsonResponse
    {
        Gate::authorize('administrar');
        $this->daEmpresa($empresa, $contratacao);
        $sentido = $request->query('sentido') === 'tirar' ? 'tirar' : 'converter';

        $recusa = Conversor::recusa($contratacao);

        return response()->json([
            'empresa' => ['nome' => $empresa->nome, 'codigo' => $empresa->codigo],
            'sistema' => $contratacao->sistema->nome,
            'sentido' => $sentido,
            // Por que não dá agora (a janela avisa e não deixa seguir).
            'recusa' => $recusa,
            ...($recusa === null ? Conversor::previa($contratacao, $sentido) : ['sistemas' => [], 'zeramento' => []]),
        ]);
    }

    /** POST empresas/{empresa}/sistemas/{contratacao}/demonstracao: confirma e começa (na fila). */
    public function store(Request $request, Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        Gate::authorize('administrar');
        $this->daEmpresa($empresa, $contratacao);
        $dados = $request->validate([
            'sentido' => ['required', Rule::in(['converter', 'tirar'])],
            'opcao' => ['required', 'string'],
            'palavra' => ['required', 'string'],
            'codigo' => ['required', 'string'],
        ], ['opcao.required' => 'Escolha uma das opções.'], ['palavra' => 'confirmação', 'codigo' => 'código da empresa']);

        $sentido = $dados['sentido'];
        $opcoes = $sentido === 'converter' ? ['com_base', 'sem_base'] : ['manter', 'zerar'];

        if (! in_array($dados['opcao'], $opcoes, true)) {
            throw ValidationException::withMessages(['opcao' => $sentido === 'converter' ? 'Escolha se insere a base de demonstração.' : 'Escolha entre manter os dados e zerar a base.']);
        }

        if ($sentido === 'converter' && $contratacao->demonstracao) {
            throw ValidationException::withMessages(['demonstracao' => 'Já está em demonstração.']);
        }

        if ($sentido === 'tirar' && ! $contratacao->demonstracao) {
            throw ValidationException::withMessages(['demonstracao' => 'Não está em demonstração.']);
        }

        $palavra = match (true) {
            $sentido === 'converter' => self::PALAVRAS['converter'],
            $dados['opcao'] === 'zerar' => self::PALAVRAS['zerar'],
            default => self::PALAVRAS['manter'],
        };

        if (trim($dados['palavra']) !== $palavra) {
            throw ValidationException::withMessages(['palavra' => "Digite {$palavra}, em letras maiúsculas."]);
        }

        if (trim($dados['codigo']) !== $empresa->codigo) {
            throw ValidationException::withMessages(['codigo' => "Digite o código da empresa ({$empresa->codigo})."]);
        }

        if (($recusa = Conversor::recusa($contratacao)) !== null) {
            throw ValidationException::withMessages(['demonstracao' => $recusa]);
        }

        $usuario = Auth::user() instanceof Usuario ? Auth::user() : null;
        $conversao = Conversor::preparar($contratacao, $sentido, $dados['opcao'], $usuario);
        Registros::registrar('demonstracao.confirmada', "Confirmou: {$conversao->descricao}.", $empresa, ['conversao' => $conversao->id, 'sentido' => $sentido, 'opcao' => $dados['opcao']]);
        ExecutarConversao::dispatch($conversao->id);

        return back()->with('toast', ['type' => 'success', 'message' => ($sentido === 'converter' ? 'Convertendo em demonstração' : 'Tirando da demonstração').': acompanhe os passos.']);
    }

    /** GET conversoes/{conversao}: os passos (a tela acompanha). */
    public function show(ConversaoDeDemonstracao $conversao): JsonResponse
    {
        return response()->json([...$conversao->paraATela(), 'demonstracao' => $conversao->contratacao->demonstracao]);
    }

    /** POST conversoes/{conversao}/tentar-de-novo: continua do passo que parou. */
    public function tentarDeNovo(ConversaoDeDemonstracao $conversao): RedirectResponse
    {
        Gate::authorize('administrar');

        if (! $conversao->podeTentarDeNovo()) {
            throw ValidationException::withMessages(['demonstracao' => 'Só dá para tentar de novo uma conversão que parou.']);
        }

        Conversor::recomecar($conversao);
        Registros::registrar('demonstracao.tentar_de_novo', "Tentou de novo: {$conversao->descricao}.", $conversao->empresa, ['conversao' => $conversao->id, 'sentido' => $conversao->sentido, 'opcao' => $conversao->opcao]);
        ExecutarConversao::dispatch($conversao->id);

        return back()->with('toast', ['type' => 'success', 'message' => 'Continuando do passo que parou.']);
    }

    private function daEmpresa(Empresa $empresa, Contratacao $contratacao): void
    {
        abort_unless($contratacao->empresa_id === $empresa->id, 404);
    }
}
