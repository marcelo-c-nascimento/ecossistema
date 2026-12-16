<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Um item do cadastro único de Sistemas: Sistema, Subsistema e/ou Serviço.
 *
 * @property int $id
 * @property string $codigo
 * @property string $nome
 * @property string|null $descricao
 * @property bool $e_sistema
 * @property bool $e_subsistema
 * @property bool $e_servico
 */
class Sistema extends Model
{
    protected $table = 'sistemas';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['e_sistema' => 'boolean', 'e_subsistema' => 'boolean', 'e_servico' => 'boolean'];
    }

    /**
     * Em quais sistemas este item pode ser ligado.
     *
     * @return BelongsToMany<Sistema, $this>
     */
    public function ligaEm(): BelongsToMany
    {
        return $this->belongsToMany(Sistema::class, 'onde_pode_ligar', 'sistema_id', 'dentro_de_id')->orderBy('nome');
    }

    /**
     * Os itens que podem ser ligados dentro deste sistema.
     *
     * @return BelongsToMany<Sistema, $this>
     */
    public function podemLigarAqui(): BelongsToMany
    {
        return $this->belongsToMany(Sistema::class, 'onde_pode_ligar', 'dentro_de_id', 'sistema_id')->orderBy('nome');
    }

    /** @return HasMany<ItemConfiguravel, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(ItemConfiguravel::class)->orderBy('ordem')->orderBy('id');
    }

    /** @return HasMany<Contratacao, $this> */
    public function contratacoes(): HasMany
    {
        return $this->hasMany(Contratacao::class);
    }

    /** @param Builder<Sistema> $query */
    public function scopeServicos(Builder $query): void
    {
        $query->where('e_servico', true);
    }

    /** @return list<string> */
    public function papeis(): array
    {
        return array_values(array_filter([
            $this->e_sistema ? 'Sistema' : null,
            $this->e_subsistema ? 'Subsistema' : null,
            $this->e_servico ? 'Serviço' : null,
        ]));
    }
}
