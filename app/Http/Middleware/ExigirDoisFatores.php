<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * A verificação em duas etapas é obrigatória no Ecossistema: sem ela confirmada, só a tela de
 * segurança da conta (Minha conta › Senha e verificação).
 */
class ExigirDoisFatores
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof Usuario && ! $usuario->temDoisFatores()) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'Ative a verificação em duas etapas para usar o Ecossistema.']);

            return redirect()->route('conta.seguranca');
        }

        return $next($request);
    }
}
