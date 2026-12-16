<?php

namespace Database\Factories;

use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Empresa>
 */
class EmpresaFactory extends Factory
{
    protected $model = Empresa::class;

    public function definition(): array
    {
        return [
            'codigo' => fn () => Empresa::proximoCodigo(),
            'nome' => 'Empresa de teste '.fake()->unique()->numberBetween(1, 99999),
            'situacao' => 'ativa',
        ];
    }
}
