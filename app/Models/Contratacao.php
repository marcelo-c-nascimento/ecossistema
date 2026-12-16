<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * O que a empresa tem: um sistema contratado (dentro_de_id vazio) ou, dentro dele, um subsistema
 * ou serviço ligado ou desligado. Nesta etapa só registra a escolha: a ligação de verdade nos
 * sistemas é a Etapa 2.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $sistema_id
 * @property int|null $dentro_de_id
 * @property bool $ligado
 * @property CarbonImmutable|null $mudou_em
 * @property-read Empresa $empresa
 * @property-read Sistema $sistema
 * @property-read Contratacao|null $dentroDe
 */
class Contratacao extends Model
{
    protected $table = 'contratacoes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ligado' => 'boolean', 'mudou_em' => 'datetime'];
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** @return BelongsTo<Sistema, $this> */
    public function sistema(): BelongsTo
    {
        return $this->belongsTo(Sistema::class);
    }

    /** @return BelongsTo<Contratacao, $this> */
    public function dentroDe(): BelongsTo
    {
        return $this->belongsTo(Contratacao::class, 'dentro_de_id');
    }

    /** @return HasMany<Contratacao, $this> */
    public function dentro(): HasMany
    {
        return $this->hasMany(Contratacao::class, 'dentro_de_id');
    }
}
