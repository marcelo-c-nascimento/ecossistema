<?php

namespace App\Models;

use App\Enums\SituacaoDaEmpresa;
use Carbon\CarbonImmutable;
use Database\Factories\EmpresaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Uma empresa cliente da MarkCel. O código é numérico, de 4 dígitos ("0001"), gerado pelo
 * Ecossistema na criação e nunca muda. O identificador em cada sistema (o slug) fica na
 * contratação.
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
 * @property int|null $grupo_id
 * @property SituacaoDaEmpresa $situacao
 * @property CarbonImmutable|null $suspensa_em
 * @property string|null $motivo_da_suspensao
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

    /**
     * Cria a empresa com o próximo código (o maior + 1). Uma trava do banco impede duas criações
     * ao mesmo tempo de pegarem o mesmo número.
     *
     * @param  array<string, mixed>  $atributos
     */
    public static function criarComCodigo(array $atributos): self
    {
        return DB::transaction(function () use ($atributos) {
            DB::select('select pg_advisory_xact_lock(?)', [7310001]);

            $codigo = self::proximoCodigo();
            DB::table('ultimo_codigo_de_empresa')->updateOrInsert(['id' => 1], ['ultimo' => (int) $codigo]);

            return self::query()->create([...$atributos, 'codigo' => $codigo]);
        });
    }

    /**
     * O próximo código: depois do último já dado (o de uma empresa excluída nunca volta) e do maior
     * entre as empresas que existem.
     */
    public static function proximoCodigo(): string
    {
        $maior = (int) self::query()->whereRaw("codigo ~ '^[0-9]{4}\$'")->max('codigo');
        $ultimo = (int) DB::table('ultimo_codigo_de_empresa')->where('id', 1)->value('ultimo');

        return str_pad((string) (max($maior, $ultimo) + 1), 4, '0', STR_PAD_LEFT);
    }

    /** @return BelongsTo<GrupoDeEmpresas, $this> */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(GrupoDeEmpresas::class, 'grupo_id');
    }

    /** @return HasMany<Contratacao, $this> */
    public function contratacoes(): HasMany
    {
        return $this->hasMany(Contratacao::class);
    }
}
