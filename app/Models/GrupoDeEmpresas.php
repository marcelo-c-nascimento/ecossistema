<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Empresas do mesmo dono (cada uma com o seu código e os seus dados).
 *
 * @property int $id
 * @property string $nome
 */
class GrupoDeEmpresas extends Model
{
    protected $table = 'grupos_de_empresas';

    protected $guarded = ['id'];

    /** @return HasMany<Empresa, $this> */
    public function empresas(): HasMany
    {
        return $this->hasMany(Empresa::class, 'grupo_id');
    }
}
