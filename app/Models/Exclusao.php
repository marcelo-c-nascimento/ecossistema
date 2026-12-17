<?php

namespace App\Models;

use App\Enums\SituacaoDoPasso;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma exclusão: apagar a empresa inteira (alvo "empresa") ou tirar um sistema dela (alvo
 * "contratacao") dentro de cada sistema, subsistema e serviço, passo a passo. Fica depois de
 * terminada (a empresa e a contratação apagadas viram nulo); "Tentar de novo" continua do passo
 * que parou.
 *
 * @property int $id
 * @property int|null $empresa_id
 * @property int|null $contratacao_id
 * @property int|null $usuario_id
 * @property string $alvo empresa ou contratacao
 * @property string $descricao
 * @property string $situacao em_andamento, feita, falhou ou substituida
 * @property list<array{chave: string, tipo: string, contratacao_id: int, sistema: string, nome: string, situacao: string, mensagem: string|null, em: string|null}> $passos
 * @property CarbonImmutable|null $terminada_em
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Empresa|null $empresa
 * @property-read Contratacao|null $contratacao
 * @property-read Usuario|null $usuario
 */
class Exclusao extends Model
{
    protected $table = 'exclusoes';

    protected $guarded = ['id'];

    protected $attributes = ['passos' => '[]'];

    protected function casts(): array
    {
        return ['passos' => 'array', 'terminada_em' => 'datetime'];
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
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

    /** A que falhou, ou a que está "em andamento" há mais de 15 minutos (o processo parou). */
    public function podeTentarDeNovo(): bool
    {
        return $this->situacao === 'falhou'
            || ($this->situacao === 'em_andamento' && $this->updated_at->lt(now()->subMinutes(15)));
    }

    /** @return array<string, mixed> */
    public function paraATela(): array
    {
        return [
            'id' => $this->id,
            'alvo' => $this->alvo,
            'contratacaoId' => $this->contratacao_id,
            'descricao' => $this->descricao,
            'situacao' => $this->situacao,
            'iniciadaEm' => $this->created_at->toIso8601String(),
            'terminadaEm' => $this->terminada_em?->toIso8601String(),
            'podeTentarDeNovo' => $this->podeTentarDeNovo(),
            'passos' => array_map(fn (array $p) => [
                'chave' => $p['chave'],
                'sistema' => $p['sistema'],
                'nome' => $p['nome'],
                'situacao' => $p['situacao'],
                'rotulo' => SituacaoDoPasso::from($p['situacao'])->rotulo(),
                'mensagem' => $p['mensagem'],
                'em' => $p['em'],
            ], $this->passos),
        ];
    }
}
