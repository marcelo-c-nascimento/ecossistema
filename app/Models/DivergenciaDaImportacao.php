<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma diferença entre os sistemas achada na importação, para a equipe conferir.
 *
 * @property int $id
 * @property int|null $importacao_id
 * @property string $chave
 * @property string $tipo
 * @property string|null $sistema
 * @property string|null $identificador
 * @property int|null $empresa_id
 * @property string $descricao
 * @property CarbonImmutable|null $vista_em
 * @property CarbonImmutable|null $conferida_em
 * @property int|null $conferida_por_id
 * @property CarbonImmutable $created_at
 * @property-read Empresa|null $empresa
 * @property-read Usuario|null $conferidaPor
 */
class DivergenciaDaImportacao extends Model
{
    protected $table = 'divergencias_da_importacao';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['vista_em' => 'datetime', 'conferida_em' => 'datetime'];
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** @return BelongsTo<Usuario, $this> */
    public function conferidaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'conferida_por_id');
    }
}
