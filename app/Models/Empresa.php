<?php

namespace App\Models;

use App\Enums\SituacaoDaEmpresa;
use Carbon\CarbonImmutable;
use Database\Factories\EmpresaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma empresa cliente da MarkCel. O código é o identificador curto, o mesmo em todos os sistemas.
 *
 * @property int $id
 * @property string $codigo
 * @property string $nome
 * @property string|null $razao_social
 * @property string|null $documento
 * @property string|null $email
 * @property string|null $telefone
 * @property string|null $cidade
 * @property string|null $uf
 * @property string|null $observacoes
 * @property int $tipo_de_empresa_id
 * @property int|null $grupo_id
 * @property SituacaoDaEmpresa $situacao
 * @property CarbonImmutable|null $suspensa_em
 * @property string|null $motivo_da_suspensao
 * @property-read TipoDeEmpresa $tipo
 * @property-read GrupoDeEmpresas|null $grupo
 */
class Empresa extends Model
{
    /** @use HasFactory<EmpresaFactory> */
    use HasFactory;

    protected $table = 'empresas';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['situacao' => SituacaoDaEmpresa::class, 'suspensa_em' => 'datetime'];
    }

    /** @return BelongsTo<TipoDeEmpresa, $this> */
    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoDeEmpresa::class, 'tipo_de_empresa_id');
    }

    /** @return BelongsTo<GrupoDeEmpresas, $this> */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(GrupoDeEmpresas::class, 'grupo_id');
    }

    /** @return BelongsToMany<AreaDeAtuacao, $this> */
    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(AreaDeAtuacao::class, 'areas_da_empresa', 'empresa_id', 'area_de_atuacao_id')
            ->withPivot('principal')->orderByPivot('principal', 'desc')->orderBy('nome');
    }

    /** @return HasMany<Contratacao, $this> */
    public function contratacoes(): HasMany
    {
        return $this->hasMany(Contratacao::class);
    }

    /** @return HasMany<ValorConfigurado, $this> */
    public function valores(): HasMany
    {
        return $this->hasMany(ValorConfigurado::class);
    }
}
