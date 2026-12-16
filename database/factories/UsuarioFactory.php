<?php

namespace Database\Factories;

use App\Enums\PapelDoUsuario;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Usuario>
 */
class UsuarioFactory extends Factory
{
    protected $model = Usuario::class;

    public function definition(): array
    {
        return [
            'nome' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'papel' => PapelDoUsuario::Suporte,
            'ativo' => true,
            'password' => 'senha-de-teste-123',
            'remember_token' => Str::random(10),
        ];
    }

    /** Com a verificação em duas etapas confirmada (sem ela, o Ecossistema só abre Minha conta). */
    public function comDoisFatores(): static
    {
        return $this->state(fn () => [
            'two_factor_secret' => encrypt('SEGREDODETESTE234567'),
            'two_factor_recovery_codes' => encrypt(json_encode(['codigo-1', 'codigo-2'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
