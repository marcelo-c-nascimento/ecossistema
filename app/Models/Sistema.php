<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
 * @property string|null $endereco_da_api
 * @property string|null $segredo_da_api
 * @property bool $pede_administrador
 * @property array<string, mixed>|null $estado o último GET estado do sistema
 * @property CarbonImmutable|null $estado_lido_em
 * @property-read Collection<int, ModuloDoSistema> $modulos
 */
class Sistema extends Model
{
    protected $table = 'sistemas';

    protected $guarded = ['id'];

    protected $hidden = ['segredo_da_api'];

    protected function casts(): array
    {
        return [
            'e_sistema' => 'boolean',
            'e_subsistema' => 'boolean',
            'e_servico' => 'boolean',
            'segredo_da_api' => 'encrypted',
            'pede_administrador' => 'boolean',
            'estado' => 'array',
            'estado_lido_em' => 'datetime',
        ];
    }

    /** Só Serviço (nem Sistema-dentro, nem Subsistema): pode ser ligado em qualquer Sistema. */
    public function soServico(): bool
    {
        return $this->e_servico && ! $this->e_subsistema;
    }

    /** Se este item pode ser ligado dentro do sistema dado. */
    public function podeLigarDentroDe(Sistema $hospedeiro): bool
    {
        if ($hospedeiro->id === $this->id || ! $hospedeiro->e_sistema) {
            return false;
        }

        if ($this->soServico()) {
            return true;
        }

        return $this->e_subsistema && $this->ligaEm()->whereKey($hospedeiro->id)->exists();
    }

    /** A API está configurada (endereço e segredo): dá para ativar e importar. */
    public function temApi(): bool
    {
        return filled($this->endereco_da_api) && filled($this->segredo_da_api);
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
     * Os subsistemas que informam que podem ser ligados dentro deste sistema.
     *
     * @return BelongsToMany<Sistema, $this>
     */
    public function subsistemasQueLigamAqui(): BelongsToMany
    {
        return $this->belongsToMany(Sistema::class, 'onde_pode_ligar', 'dentro_de_id', 'sistema_id')->orderBy('nome');
    }

    /**
     * Tudo o que pode ser ligado dentro deste sistema: os subsistemas que dizem que podem e, se
     * ele é Sistema, todos os itens que são só Serviço.
     *
     * @return Collection<int, Sistema>
     */
    public function podemLigarAqui(): Collection
    {
        if (! $this->e_sistema) {
            return new Collection;
        }

        $subsistemas = $this->subsistemasQueLigamAqui()->where('e_subsistema', true)->get();
        $servicos = Sistema::query()->where('e_servico', true)->where('e_subsistema', false)->whereKeyNot($this->id)->get();

        return $subsistemas->merge($servicos)->sortBy(fn (Sistema $s) => mb_strtolower($s->nome))->values();
    }

    /** @return HasMany<ModuloDoSistema, $this> */
    public function modulos(): HasMany
    {
        return $this->hasMany(ModuloDoSistema::class)->orderBy('ordem')->orderBy('id');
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
