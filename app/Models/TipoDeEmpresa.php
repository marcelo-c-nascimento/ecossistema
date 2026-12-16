<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Um tipo de empresa (cadastrável). Preenche os itens configuráveis dos sistemas.
 *
 * @property int $id
 * @property string $codigo
 * @property string $nome
 * @property string|null $descricao
 */
class TipoDeEmpresa extends Model
{
    protected $table = 'tipos_de_empresa';

    protected $guarded = ['id'];

    /** @return HasMany<AreaDeAtuacao, $this> */
    public function areas(): HasMany
    {
        return $this->hasMany(AreaDeAtuacao::class)->orderBy('nome');
    }

    /** @return HasMany<Empresa, $this> */
    public function empresas(): HasMany
    {
        return $this->hasMany(Empresa::class);
    }

    /** @return HasMany<ValorConfigurado, $this> */
    public function valores(): HasMany
    {
        return $this->hasMany(ValorConfigurado::class);
    }
}
