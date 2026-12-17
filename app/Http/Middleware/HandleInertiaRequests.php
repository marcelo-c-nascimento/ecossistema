<?php

namespace App\Http\Middleware;

use App\Models\Sistema;
use App\Models\Usuario;
use App\Support\VersaoDoCodigo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $usuario = Auth::user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'usuario' => $usuario instanceof Usuario ? [
                    'id' => $usuario->id,
                    'nome' => $usuario->nome,
                    'email' => $usuario->email,
                    'papel' => $usuario->papel->value,
                    'administrador' => $usuario->eAdministrador(),
                ] : null,
            ],
            // O grupo "Serviços" do menu: uma entrada por item marcado como Serviço.
            'servicos' => fn () => $usuario instanceof Usuario
                ? Sistema::query()->servicos()->orderBy('nome')->get(['codigo', 'nome'])
                : [],
            'toast' => fn () => $this->toast($request),
            // A versão do código em execução, só o número X.Y.Z (o arquivo VERSAO, a última tag ou "desconhecida").
            'versao' => fn () => app(VersaoDoCodigo::class)->atual(),
            // O resultado do envio a cada sistema (suspender, reativar, módulos, desligar).
            'resultados' => fn () => $request->hasSession() ? $request->session()->get('resultados') : null,
        ];
    }

    /**
     * O aviso da sessão, com uma identidade própria a cada resposta (o mesmo "salvo" duas vezes
     * seguidas aparece as duas vezes).
     *
     * @return array<string, mixed>|null
     */
    private function toast(Request $request): ?array
    {
        $toast = $request->hasSession() ? $request->session()->get('toast') : null;

        return is_array($toast) ? [...$toast, 'id' => (string) Str::uuid()] : null;
    }
}
