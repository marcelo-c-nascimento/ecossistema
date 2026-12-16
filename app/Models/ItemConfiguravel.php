<?php

namespace App\Models;

use App\Enums\EspecieDoItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Um item que um sistema, subsistema ou serviço declara como configurável. O tipo de empresa o
 * preenche, a área de atuação pode sobrepor e a empresa pode ajustar (se empresa_ajusta).
 *
 * @property int $id
 * @property int $sistema_id
 * @property string $chave
 * @property string $rotulo
 * @property string|null $grupo
 * @property EspecieDoItem $especie
 * @property mixed $padrao
 * @property string|null $ajuda
 * @property bool $empresa_ajusta
 * @property int $ordem
 * @property-read Sistema $sistema
 * @property-read int|null $valores_count
 */
class ItemConfiguravel extends Model
{
    protected $table = 'itens_configuraveis';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['especie' => EspecieDoItem::class, 'padrao' => 'json', 'empresa_ajusta' => 'boolean'];
    }

    /** @return BelongsTo<Sistema, $this> */
    public function sistema(): BelongsTo
    {
        return $this->belongsTo(Sistema::class);
    }

    /**
     * Os valores preenchidos (nos tipos, nas áreas e nas empresas).
     *
     * @return HasMany<ValorConfigurado, $this>
     */
    public function valores(): HasMany
    {
        return $this->hasMany(ValorConfigurado::class, 'item_configuravel_id');
    }

    /** @return array<string, mixed> */
    public function paraATela(): array
    {
        return [
            'id' => $this->id,
            'chave' => $this->chave,
            'rotulo' => $this->rotulo,
            'grupo' => $this->grupo,
            'especie' => $this->especie->value,
            'padrao' => $this->padrao,
            'ajuda' => $this->ajuda,
            'empresaAjusta' => $this->empresa_ajusta,
            'ordem' => $this->ordem,
        ];
    }
}
