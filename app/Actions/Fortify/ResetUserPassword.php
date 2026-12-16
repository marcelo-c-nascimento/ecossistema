<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\Usuario;
use App\Support\Registros\Registros;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Cria (pelo convite) ou redefine a senha de um usuário do Ecossistema.
     *
     * @param  array<string, string>  $input
     */
    public function reset(Usuario $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
        ])->save();

        Registros::registrar('conta.senha_definida', 'Definiu a senha pelo link enviado por e-mail.', $user, autor: $user);
    }
}
