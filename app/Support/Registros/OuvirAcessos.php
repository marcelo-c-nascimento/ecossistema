<?php

namespace App\Support\Registros;

use App\Models\Usuario;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Os acessos também vão para os Registros: entrar, sair, senha ou código recusados e as mudanças
 * da verificação em duas etapas. Nunca a senha nem o código digitados.
 */
class OuvirAcessos
{
    public function entrou(Login $evento): void
    {
        if ($evento->user instanceof Usuario) {
            $evento->user->forceFill(['ultimo_acesso_em' => now()])->saveQuietly();
            Registros::registrar('acesso.entrou', 'Entrou no Ecossistema.', $evento->user, autor: $evento->user);
        }
    }

    public function saiu(Logout $evento): void
    {
        if ($evento->user instanceof Usuario) {
            Registros::registrar('acesso.saiu', 'Saiu do Ecossistema.', $evento->user, autor: $evento->user);
        }
    }

    public function recusado(Failed $evento): void
    {
        $email = is_string($evento->credentials['email'] ?? null) ? $evento->credentials['email'] : '';

        Registros::registrar('acesso.recusado', 'Login recusado (e-mail ou senha errados, ou usuário desativado).', $evento->user instanceof Usuario ? $evento->user : null, ['email' => mb_substr($email, 0, 120)]);
    }

    public function codigoRecusado(TwoFactorAuthenticationFailed $evento): void
    {
        if ($evento->user instanceof Usuario) {
            Registros::registrar('acesso.codigo_recusado', 'Código da verificação em duas etapas recusado.', $evento->user, autor: $evento->user);
        }
    }

    public function doisFatoresAtivado(TwoFactorAuthenticationConfirmed $evento): void
    {
        if ($evento->user instanceof Usuario) {
            Registros::registrar('conta.dois_fatores_ativado', 'Ativou a verificação em duas etapas.', $evento->user, autor: $evento->user);
        }
    }

    public function doisFatoresDesativado(TwoFactorAuthenticationDisabled $evento): void
    {
        if ($evento->user instanceof Usuario) {
            Registros::registrar('conta.dois_fatores_desativado', 'Desativou a verificação em duas etapas.', $evento->user, autor: $evento->user);
        }
    }

    public function codigosNovos(RecoveryCodesGenerated $evento): void
    {
        if ($evento->user instanceof Usuario) {
            Registros::registrar('conta.codigos_de_recuperacao', 'Gerou novos códigos de recuperação.', $evento->user, autor: $evento->user);
        }
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $eventos): array
    {
        return [
            Login::class => 'entrou',
            Logout::class => 'saiu',
            Failed::class => 'recusado',
            TwoFactorAuthenticationFailed::class => 'codigoRecusado',
            TwoFactorAuthenticationConfirmed::class => 'doisFatoresAtivado',
            TwoFactorAuthenticationDisabled::class => 'doisFatoresDesativado',
            RecoveryCodesGenerated::class => 'codigosNovos',
        ];
    }
}
