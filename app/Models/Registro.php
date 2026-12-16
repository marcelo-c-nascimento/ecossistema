<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Uma ação feita no Ecossistema (quem, quando, o quê). Somente inserção.
 *
 * @property int $id
 * @property int|null $usuario_id
 * @property string $quem
 * @property string $origem
 * @property string $acao
 * @property string $descricao
 * @property string|null $alvo_tipo
 * @property int|null $alvo_id
 * @property array<string, mixed>|null $detalhes
 * @property string|null $ip
 * @property CarbonImmutable $created_at
 */
class Registro extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'registros';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['detalhes' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Os registros do Ecossistema não podem ser alterados.'));
        static::deleting(fn () => throw new LogicException('Os registros do Ecossistema não podem ser excluídos.'));
    }
}
