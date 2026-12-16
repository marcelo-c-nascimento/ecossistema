<?php

namespace App\Models;

use App\Enums\PapelDoUsuario;
use App\Notifications\LinkDaSenha;
use Carbon\CarbonImmutable;
use Database\Factories\UsuarioFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * Quem entra no Ecossistema: a equipe da MarkCel. O primeiro nasce pelo comando
 * ecossistema:usuario; os outros, em Usuários › Novo usuário (convite por e-mail).
 *
 * @property int $id
 * @property string $nome
 * @property string $email
 * @property PapelDoUsuario $papel
 * @property bool $ativo
 * @property string $password
 * @property string|null $two_factor_secret
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property CarbonImmutable|null $ultimo_acesso_em
 * @property CarbonImmutable $created_at
 */
class Usuario extends Authenticatable
{
    /** @use HasFactory<UsuarioFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected $table = 'usuarios';

    protected $fillable = ['nome', 'email', 'papel', 'ativo', 'password'];

    protected $hidden = ['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'papel' => PapelDoUsuario::class,
            'ativo' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'ultimo_acesso_em' => 'datetime',
        ];
    }

    public function temDoisFatores(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /** O "esqueci a senha" (em português; o convite usa a mesma notificação). */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new LinkDaSenha($token));
    }

    public function eAdministrador(): bool
    {
        return $this->papel === PapelDoUsuario::Administrador;
    }
}
