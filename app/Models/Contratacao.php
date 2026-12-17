<?php

namespace App\Models;

use App\Enums\SituacaoDaAtivacao;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * O que a empresa tem: um sistema contratado (dentro_de_id vazio) ou, dentro dele, um subsistema
 * ou serviço ligado ou desligado. O identificador é o da empresa naquele sistema (o slug que ele
 * usa no endereço e no banco): editável só antes da ativação.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $sistema_id
 * @property int|null $dentro_de_id
 * @property string|null $identificador
 * @property string|null $identificador_da_ligacao
 * @property string|null $sistema_da_ligacao O sistema ligado dono da ligação no subsistema (vazio: o do hospedeiro). subsistema: o identificador que a ligação usa no subsistema (o hospedeiro conecta por ele)
 * @property string|null $nome_no_sistema o nome que a empresa tem no sistema (lido na adoção)
 * @property bool $ligado
 * @property array<string, bool> $modulos só os desligados ({"chave": false})
 * @property bool $demonstracao
 * @property SituacaoDaAtivacao $situacao_da_ativacao
 * @property CarbonImmutable|null $ativada_em
 * @property array{token?: string, segredo_dos_avisos?: string}|null $credenciais
 * @property CarbonImmutable|null $enviada_em
 * @property string|null $erro_no_envio
 * @property array{nome?: string, email?: string}|null $administrador o primeiro administrador (antes da ativação)
 * @property string|null $endereco o endereço de acesso da empresa no sistema (enderecos.principal)
 * @property CarbonImmutable|null $mudou_em
 * @property-read Empresa $empresa
 * @property-read Sistema $sistema
 * @property-read Contratacao|null $dentroDe
 * @property-read Ativacao|null $ultimaAtivacao
 */
class Contratacao extends Model
{
    /** O identificador no sistema: o mesmo formato do slug do Encorpus. */
    public const FORMATO_DO_IDENTIFICADOR = '/^[a-z][a-z0-9-]{1,39}$/';

    protected $table = 'contratacoes';

    protected $guarded = ['id'];

    protected $hidden = ['credenciais'];

    protected $attributes = ['modulos' => '{}'];

    protected function casts(): array
    {
        return [
            'ligado' => 'boolean',
            'mudou_em' => 'datetime',
            'modulos' => 'array',
            'demonstracao' => 'boolean',
            'situacao_da_ativacao' => SituacaoDaAtivacao::class,
            'ativada_em' => 'datetime',
            'credenciais' => 'encrypted:array',
            'enviada_em' => 'datetime',
            'administrador' => 'array',
        ];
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

    /** @return HasMany<Ativacao, $this> */
    public function ativacoes(): HasMany
    {
        return $this->hasMany(Ativacao::class);
    }

    /** @return HasOne<Ativacao, $this> */
    public function ultimaAtivacao(): HasOne
    {
        return $this->hasOne(Ativacao::class)->latestOfMany();
    }

    public function ativada(): bool
    {
        return $this->situacao_da_ativacao === SituacaoDaAtivacao::Ativada;
    }

    /** A ativação que falhou, ou a que está "em andamento" há mais de 15 minutos (o processo parou). */
    public function podeTentarDeNovo(): bool
    {
        if ($this->situacao_da_ativacao === SituacaoDaAtivacao::Falhou) {
            return true;
        }

        return $this->situacao_da_ativacao === SituacaoDaAtivacao::EmAndamento
            && $this->ultimaAtivacao !== null
            && $this->ultimaAtivacao->created_at->lt(now()->subMinutes(15));
    }

    /** Um subsistema dentro de outro sistema (roda com a ligação e as credenciais). */
    public function eSubsistema(): bool
    {
        return $this->dentro_de_id !== null && $this->sistema->e_subsistema;
    }

    /** Um serviço dentro de outro sistema (vai no mapa de serviços do sistema hospedeiro). */
    public function eServico(): bool
    {
        return $this->dentro_de_id !== null && ! $this->sistema->e_subsistema;
    }

    public function moduloLigado(string $chave): bool
    {
        return ($this->modulos[$chave] ?? true) !== false;
    }

    /**
     * O mapa completo dos módulos do sistema para mandar (todos, ligados ou não).
     *
     * @return array<string, bool>
     */
    public function mapaDeModulos(): array
    {
        $mapa = [];

        foreach ($this->sistema->modulos as $modulo) {
            $mapa[$modulo->chave] = $this->moduloLigado($modulo->chave);
        }

        return $mapa;
    }
}
