<?php

namespace App\Models;

use App\Enums\SituacaoDoPasso;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma rodada de ativação de uma contratação: os passos (criar a empresa no sistema, esperar,
 * ligar, testar...) com a situação e a mensagem de cada um. "Tentar de novo" cria outra.
 *
 * @property int $id
 * @property int $contratacao_id
 * @property int|null $usuario_id
 * @property string $situacao em_andamento, feita ou falhou
 * @property list<array{chave: string, nome: string, situacao: string, mensagem: string|null, em: string|null}> $passos
 * @property array<string, mixed> $dados
 * @property CarbonImmutable|null $terminada_em
 * @property CarbonImmutable $created_at
 * @property-read Contratacao $contratacao
 * @property-read Usuario|null $usuario
 */
class Ativacao extends Model
{
    protected $table = 'ativacoes';

    protected $guarded = ['id'];

    protected $attributes = ['passos' => '[]', 'dados' => '{}'];

    protected function casts(): array
    {
        return ['passos' => 'array', 'dados' => 'array', 'terminada_em' => 'datetime'];
    }

    /** @return BelongsTo<Contratacao, $this> */
    public function contratacao(): BelongsTo
    {
        return $this->belongsTo(Contratacao::class);
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function marcarPasso(string $chave, SituacaoDoPasso $situacao, ?string $mensagem = null): void
    {
        $passos = $this->passos;

        foreach ($passos as $i => $passo) {
            if ($passo['chave'] === $chave) {
                $passos[$i]['situacao'] = $situacao->value;
                $passos[$i]['mensagem'] = $mensagem;
                $passos[$i]['em'] = now()->toIso8601String();
            }
        }

        $this->passos = $passos;
        $this->save();
    }

    /** @return array<string, mixed> */
    public function paraATela(): array
    {
        return [
            'id' => $this->id,
            'situacao' => $this->situacao,
            'iniciadaEm' => $this->created_at->toIso8601String(),
            'terminadaEm' => $this->terminada_em?->toIso8601String(),
            'passos' => array_map(fn (array $p) => [
                ...$p,
                'rotulo' => SituacaoDoPasso::from($p['situacao'])->rotulo(),
            ], $this->passos),
        ];
    }
}
