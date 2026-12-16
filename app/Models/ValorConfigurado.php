<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O valor de um item configurável num dos três níveis: o tipo de empresa, a área de atuação ou a
 * empresa (exatamente um dos três preenchido).
 *
 * @property int $id
 * @property int $item_configuravel_id
 * @property int|null $tipo_de_empresa_id
 * @property int|null $area_de_atuacao_id
 * @property int|null $empresa_id
 * @property mixed $valor
 * @property-read ItemConfiguravel $item
 */
class ValorConfigurado extends Model
{
    protected $table = 'valores_configurados';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['valor' => 'json'];
    }

    /** @return BelongsTo<ItemConfiguravel, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ItemConfiguravel::class, 'item_configuravel_id');
    }
}
