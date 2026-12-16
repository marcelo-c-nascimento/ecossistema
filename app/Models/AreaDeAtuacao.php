<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma área de atuação de um tipo de empresa (cadastrável). Pode sobrepor itens do tipo.
 *
 * @property int $id
 * @property int $tipo_de_empresa_id
 * @property string $nome
 * @property string|null $descricao
 * @property-read TipoDeEmpresa $tipo
 */
class AreaDeAtuacao extends Model
{
    protected $table = 'areas_de_atuacao';

    protected $guarded = ['id'];

    /** @return BelongsTo<TipoDeEmpresa, $this> */
    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoDeEmpresa::class, 'tipo_de_empresa_id');
    }

    /** @return BelongsToMany<Empresa, $this> */
    public function empresas(): BelongsToMany
    {
        return $this->belongsToMany(Empresa::class, 'areas_da_empresa', 'area_de_atuacao_id', 'empresa_id');
    }

    /** @return HasMany<ValorConfigurado, $this> */
    public function valores(): HasMany
    {
        return $this->hasMany(ValorConfigurado::class, 'area_de_atuacao_id');
    }
}
