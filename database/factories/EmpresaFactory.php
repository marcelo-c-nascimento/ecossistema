<?php

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\TipoDeEmpresa;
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
            'codigo' => 'empresa-'.fake()->unique()->numberBetween(1000, 99999),
            'nome' => 'Empresa de teste '.fake()->unique()->numberBetween(1, 99999),
            'tipo_de_empresa_id' => fn () => TipoDeEmpresa::query()->value('id') ?? TipoDeEmpresa::query()->create(['codigo' => 'tipo-teste', 'nome' => 'Tipo de teste'])->id,
            'situacao' => 'ativa',
        ];
    }
}
