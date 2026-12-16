<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma importação das empresas dos sistemas: a prévia (o plano) e, depois da confirmação, o que
 * foi gravado.
 *
 * @property int $id
 * @property int|null $usuario_id
 * @property string $quem
 * @property string $situacao previa ou gravada
 * @property array<string, mixed> $respostas
 * @property array<string, mixed> $plano
 * @property array<string, int> $contagens
 * @property CarbonImmutable|null $gravada_em
 * @property CarbonImmutable $created_at
 */
class Importacao extends Model
{
    protected $table = 'importacoes';

    protected $guarded = ['id'];

    protected $attributes = ['respostas' => '{}', 'plano' => '{}', 'contagens' => '{}'];

    protected function casts(): array
    {
        return ['respostas' => 'array', 'plano' => 'array', 'contagens' => 'array', 'gravada_em' => 'datetime'];
    }

    /** @return HasMany<DivergenciaDaImportacao, $this> */
    public function divergencias(): HasMany
    {
        return $this->hasMany(DivergenciaDaImportacao::class);
    }
}
