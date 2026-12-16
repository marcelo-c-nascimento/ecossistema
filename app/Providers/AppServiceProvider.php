<?php

namespace App\Providers;

use App\Models\Usuario;
use App\Support\Registros\OuvirAcessos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureDefaults();

        // Papel Administrador: tudo. Papel Suporte: consulta (e, quando o Suporte vier para cá,
        // os chamados). Toda gravação passa por este portão no servidor.
        Gate::define('administrar', fn (Usuario $usuario): bool => $usuario->eAdministrador());

        // Entrar, sair, senha errada e a verificação em duas etapas também vão para os Registros.
        Event::subscribe(OuvirAcessos::class);
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
