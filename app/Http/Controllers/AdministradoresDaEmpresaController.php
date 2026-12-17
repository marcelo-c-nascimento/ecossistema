<?php

namespace App\Http\Controllers;

use App\Models\Contratacao;
use App\Models\Empresa;
use App\Support\Integracao\ClienteDoSistema;
use App\Support\Integracao\FalhaNoSistema;
use App\Support\Registros\Registros;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Os administradores da empresa dentro de um sistema já ativado (contrato da Etapa 3, seção 2): a
 * lista vem do sistema; "Novo administrador" cria mais um e manda o convite; trocar o e-mail de um
 * reenvia o convite. Nada fica guardado aqui além dos registros.
 */
class AdministradoresDaEmpresaController extends Controller
{
    /** A lista atual, lida do sistema na hora (a tela pede depois de abrir). */
    public function index(Empresa $empresa, Contratacao $contratacao): JsonResponse
    {
        $this->conferir($empresa, $contratacao);

        try {
            $resposta = ClienteDoSistema::para($contratacao->sistema)->get("empresas/{$contratacao->identificador}/administradores");
        } catch (FalhaNoSistema $e) {
            return response()->json(['mensagem' => $e->getMessage()], 502);
        }

        $lista = is_array($resposta['administradores'] ?? null) ? $resposta['administradores'] : [];

        return response()->json(['administradores' => array_values(array_map(fn (mixed $a): array => $this->administrador(is_array($a) ? $a : []), $lista))]);
    }

    public function store(Request $request, Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        $this->conferir($empresa, $contratacao);
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
        ], [], ['email' => 'e-mail']);
        $sistema = $contratacao->sistema;

        try {
            $resposta = ClienteDoSistema::para($sistema)->post("empresas/{$contratacao->identificador}/administradores", ['nome' => trim($dados['nome']), 'email' => trim($dados['email'])]);
        } catch (FalhaNoSistema $e) {
            Registros::registrar('empresa.administrador_falhou', "Não conseguiu criar um administrador de {$empresa->nome} em {$sistema->nome}: {$e->getMessage()}", $empresa, ['contratacao' => $contratacao->id]);

            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }

        $novo = $this->administrador(is_array($resposta['administrador'] ?? null) ? $resposta['administrador'] : []);
        Registros::registrar('empresa.administrador_criado', "Criou o administrador {$novo['nome']} de {$empresa->nome} em {$sistema->nome} e mandou o convite.", $empresa, ['contratacao' => $contratacao->id, 'administrador' => $novo['id']]);

        return back()->with('toast', ['type' => 'success', 'message' => "Administrador criado. {$sistema->nome} mandou o convite."]);
    }

    /** Troca o e-mail de um administrador e reenvia o convite (os outros não mudam). */
    public function update(Request $request, Empresa $empresa, Contratacao $contratacao, int $administrador): RedirectResponse
    {
        $this->conferir($empresa, $contratacao);
        $dados = $request->validate(['email' => ['required', 'email', 'max:255']], [], ['email' => 'e-mail']);
        $sistema = $contratacao->sistema;

        try {
            $resposta = ClienteDoSistema::para($sistema)->put("empresas/{$contratacao->identificador}/administradores/{$administrador}", ['email' => trim($dados['email'])]);
        } catch (FalhaNoSistema $e) {
            Registros::registrar('empresa.administrador_falhou', "Não conseguiu trocar o e-mail de um administrador de {$empresa->nome} em {$sistema->nome}: {$e->getMessage()}", $empresa, ['contratacao' => $contratacao->id, 'administrador' => $administrador]);

            throw ValidationException::withMessages(["email_{$administrador}" => $e->getMessage()]);
        }

        $alterado = $this->administrador(is_array($resposta['administrador'] ?? null) ? $resposta['administrador'] : []);
        Registros::registrar('empresa.administrador_email_trocado', "Trocou o e-mail do administrador {$alterado['nome']} de {$empresa->nome} em {$sistema->nome} e reenviou o convite.", $empresa, ['contratacao' => $contratacao->id, 'administrador' => $administrador]);

        return back()->with('toast', ['type' => 'success', 'message' => "E-mail trocado. {$sistema->nome} reenviou o convite."]);
    }

    /** Só na contratação principal, ativada, de um sistema que tem administradores por empresa. */
    private function conferir(Empresa $empresa, Contratacao $contratacao): void
    {
        abort_unless($contratacao->empresa_id === $empresa->id && $contratacao->dentro_de_id === null, 404);
        $contratacao->loadMissing('sistema');

        if (! $contratacao->ativada() || ($contratacao->sistema->estado['caracteristicas']['administradores'] ?? false) !== true) {
            abort(404);
        }
    }

    /**
     * @param  array<mixed>  $a
     * @return array{id: int, nome: string, email: string, situacao: string, ultimo_acesso_em: string|null}
     */
    private function administrador(array $a): array
    {
        $situacao = $a['situacao'] ?? null;

        return [
            'id' => (int) ($a['id'] ?? 0),
            'nome' => is_string($a['nome'] ?? null) ? $a['nome'] : '',
            'email' => is_string($a['email'] ?? null) ? $a['email'] : '',
            'situacao' => in_array($situacao, ['convidado', 'ativo', 'inativo'], true) ? $situacao : 'ativo',
            'ultimo_acesso_em' => is_string($a['ultimo_acesso_em'] ?? null) ? $a['ultimo_acesso_em'] : null,
        ];
    }
}
