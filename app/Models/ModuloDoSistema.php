<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um módulo que o sistema tem (e que a MarkCel liga ou desliga por empresa). A chave é a que o
 * sistema usa no mapa de módulos.
 *
 * @property int $id
 * @property int $sistema_id
 * @property string $chave
 * @property string $nome
 * @property string|null $descricao
 * @property int $ordem
 * @property bool $fora_do_sistema
 * @property-read Sistema $sistema
 */
class ModuloDoSistema extends Model
{
    protected $table = 'modulos_do_sistema';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['fora_do_sistema' => 'boolean'];
    }

    /** @return BelongsTo<Sistema, $this> */
    public function sistema(): BelongsTo
    {
        return $this->belongsTo(Sistema::class);
    }
}
