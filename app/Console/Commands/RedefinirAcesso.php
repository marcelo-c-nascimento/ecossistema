<?php

namespace App\Console\Commands;

use App\Models\Usuario;
use App\Support\Registros\Registros;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Emergência: troca a senha de um usuário (pedida sem aparecer na tela) e apaga a verificação em
 * duas etapas dele, que volta a ser configurada no próximo acesso.
 */
class RedefinirAcesso extends Command
{
    protected $signature = 'ecossistema:redefinir-acesso {email}';

    protected $description = 'Troca a senha e apaga a verificação em duas etapas de um usuário do Ecossistema';

    public function handle(): int
    {
        $usuario = Usuario::query()->where('email', Str::lower((string) $this->argument('email')))->first();

        if ($usuario === null) {
            $this->error('Nenhum usuário com esse e-mail.');

            return self::FAILURE;
        }

        $senha = (string) $this->secret('Nova senha (não aparece na tela)');
        $confirmacao = (string) $this->secret('Repita a senha');

        $validacao = Validator::make(['password' => $senha, 'password_confirmation' => $confirmacao], ['password' => ['required', Password::defaults(), 'confirmed']]);

        if ($validacao->fails()) {
            foreach ($validacao->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        $usuario->forceFill([
            'password' => $senha,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        Registros::registrar('usuario.acesso_redefinido', "Redefiniu a senha e a verificação em duas etapas de {$usuario->nome} pelo comando.", $usuario);
        $this->info('Senha trocada. A verificação em duas etapas será configurada de novo no próximo acesso.');

        return self::SUCCESS;
    }
}
