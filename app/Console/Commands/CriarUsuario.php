<?php

namespace App\Console\Commands;

use App\Enums\PapelDoUsuario;
use App\Models\Usuario;
use App\Support\Registros\Registros;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Cria o primeiro usuário do Ecossistema (os outros nascem em Usuários › Novo usuário). A senha é
 * pedida no terminal sem aparecer na tela, nunca por argumento. A verificação em duas etapas é
 * configurada no primeiro acesso.
 */
class CriarUsuario extends Command
{
    protected $signature = 'ecossistema:usuario {email} {--nome= : O nome de quem vai usar} {--papel=administrador : administrador ou suporte}';

    protected $description = 'Cria um usuário do Ecossistema (a senha é pedida sem aparecer na tela)';

    public function handle(): int
    {
        $email = Str::lower((string) $this->argument('email'));
        $nome = trim((string) ($this->option('nome') ?: $this->ask('Nome')));
        $papel = PapelDoUsuario::tryFrom((string) $this->option('papel'));

        if ($papel === null) {
            $this->error('Papel inválido: use administrador ou suporte.');

            return self::FAILURE;
        }

        if (Usuario::query()->where('email', $email)->exists()) {
            $this->error('Já existe um usuário com esse e-mail. Para trocar a senha, use ecossistema:redefinir-acesso.');

            return self::FAILURE;
        }

        $senha = (string) $this->secret('Senha (não aparece na tela)');
        $confirmacao = (string) $this->secret('Repita a senha');

        $validacao = Validator::make(
            ['email' => $email, 'nome' => $nome, 'password' => $senha, 'password_confirmation' => $confirmacao],
            ['email' => ['required', 'email', 'max:255'], 'nome' => ['required', 'string', 'max:120'], 'password' => ['required', Password::defaults(), 'confirmed']],
        );

        if ($validacao->fails()) {
            foreach ($validacao->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        $usuario = Usuario::query()->create(['nome' => $nome, 'email' => $email, 'papel' => $papel, 'password' => $senha]);
        Registros::registrar('usuario.criado', "Criou o usuário {$usuario->nome} ({$papel->rotulo()}) pelo comando.", $usuario, ['papel' => $papel->value]);

        $this->info('Usuário criado. Entre em '.url('/login').' e ative a verificação em duas etapas no primeiro acesso.');

        return self::SUCCESS;
    }
}
