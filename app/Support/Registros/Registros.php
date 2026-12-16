<?php

namespace App\Support\Registros;

use App\Models\Registro;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Registra toda ação no Ecossistema (quem, quando, o quê). Somente inserção. Sem segredos nem
 * dados pessoais de clientes das empresas: só o que a equipe fez.
 */
class Registros
{
    /**
     * @param  array<string, mixed>  $detalhes
     */
    public static function registrar(string $acao, string $descricao, ?Model $alvo = null, array $detalhes = [], ?Usuario $autor = null): Registro
    {
        $autor ??= Auth::user() instanceof Usuario ? Auth::user() : null;
        $console = app()->runningInConsole() && ! app()->runningUnitTests();

        return Registro::query()->create([
            'usuario_id' => $autor?->id,
            'quem' => $autor !== null ? $autor->nome : ($console ? 'Comando' : 'Sistema'),
            'origem' => $console ? 'comando' : 'tela',
            'acao' => $acao,
            'descricao' => $descricao,
            'alvo_tipo' => $alvo ? class_basename($alvo) : null,
            'alvo_id' => $alvo?->getKey(),
            'detalhes' => $detalhes ?: null,
            'ip' => $console ? null : request()->ip(),
        ]);
    }
}
