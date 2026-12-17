<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma execução do ecossistema:backup: o resultado de cada parte (banco, arquivos, retenção).
 * O Início mostra a última e avisa quando falhou ou atrasou (SituacaoDosBackups).
 *
 * @property int $id
 * @property CarbonImmutable $iniciado_em
 * @property CarbonImmutable $terminado_em
 * @property bool $ok
 * @property list<array{parte: string, ok: bool, erro: string|null}> $partes
 */
class BackupExecutado extends Model
{
    protected $table = 'backups_executados';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'iniciado_em' => 'immutable_datetime',
            'terminado_em' => 'immutable_datetime',
            'ok' => 'boolean',
            'partes' => 'array',
        ];
    }

    /**
     * Grava o resultado de uma execução.
     *
     * @param  array<string, array{ok: bool, erro: string|null}>  $partes
     */
    public static function registrar(CarbonImmutable $iniciadoEm, array $partes): self
    {
        $lista = [];

        foreach ($partes as $parte => $resultado) {
            $lista[] = ['parte' => $parte, 'ok' => $resultado['ok'], 'erro' => $resultado['erro']];
        }

        return self::query()->create([
            'iniciado_em' => $iniciadoEm,
            'terminado_em' => now(),
            'ok' => collect($lista)->every(fn (array $p): bool => $p['ok']),
            'partes' => $lista,
        ]);
    }
}
