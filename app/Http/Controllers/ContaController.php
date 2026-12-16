<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Models\Usuario;
use App\Support\Registros\Registros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

/** Minha conta: o perfil, a senha e a verificação em duas etapas de quem está logado. */
class ContaController extends Controller
{
    use PasswordValidationRules;

    public function perfil(Request $request): Response
    {
        $usuario = $this->usuario($request);

        return Inertia::render('conta/Perfil', [
            'usuario' => [...$usuario->only(['nome', 'email']), 'papel' => $usuario->papel->rotulo()],
        ]);
    }

    public function salvarPerfil(Request $request): RedirectResponse
    {
        $usuario = $this->usuario($request);

        $usuario->update($request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('usuarios')->ignore($usuario)],
        ]));

        Registros::registrar('conta.perfil_alterado', 'Alterou o próprio perfil.', $usuario, ['campos' => array_keys($usuario->getChanges())]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Perfil salvo.']);
    }

    public function seguranca(Request $request): Response
    {
        return Inertia::render('conta/Seguranca', [
            'twoFactorEnabled' => $this->usuario($request)->temDoisFatores(),
            'requiresConfirmation' => Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm'),
        ]);
    }

    public function salvarSenha(Request $request): RedirectResponse
    {
        $usuario = $this->usuario($request);

        $dados = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => $this->passwordRules(),
        ], [], ['current_password' => 'senha atual', 'password' => 'nova senha']);

        $usuario->update(['password' => $dados['password']]);
        Registros::registrar('conta.senha_alterada', 'Trocou a própria senha.', $usuario);

        return back()->with('toast', ['type' => 'success', 'message' => 'Senha alterada.']);
    }

    private function usuario(Request $request): Usuario
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof Usuario, 403);

        return $usuario;
    }
}
