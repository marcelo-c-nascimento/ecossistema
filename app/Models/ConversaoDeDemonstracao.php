<?php

namespace App\Models;

use App\Enums\SituacaoDoPasso;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma conversão em demonstração (sentido "converter") ou a volta (sentido "tirar") de um sistema
 * contratado, com os subsistemas dentro dele, passo a passo em cada sistema. A opção: com_base ou
 * sem_base (converter); manter ou zerar (tirar). "Tentar de novo" continua do passo que parou.
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $contratacao_id
 * @property int|null $usuario_id
 * @property string $sentido converter ou tirar
 * @property string $opcao com_base, sem_base, manter ou zerar
 * @property string $descricao
 * @property string $situacao em_andamento, feita, falhou ou substituida
 * @property list<array{chave: string, tipo: string, contratacao_id: int, sistema: string, nome: string, situacao: string, mensagem: string|null, em: string|null}> $passos
 * @property CarbonImmutable|null $terminada_em
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Empresa $empresa
 * @property-read Contratacao $contratacao
 * @property-read Usuario|null $usuario
 */
class ConversaoDeDemonstracao extends Model
{
    protected $table = 'conversoes_de_demonstracao';

    protected $guarded = ['id'];

    protected $attributes = ['passos' => '[]'];

    /** Rótulos das opções (para a tela e os registros). */
    public const OPCOES = [
        'com_base' => 'com a base de demonstração inserida junto com o que já existe',
        'sem_base' => 'sem inserir a base de demonstração',
        'manter' => 'mantendo os dados como estão',
        'zerar' => 'zerando a base',
    ];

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

    /** A que falhou, ou a que está "em andamento" há mais de 30 minutos (o processo parou). */
    public function podeTentarDeNovo(): bool
    {
        return $this->situacao === 'falhou'
            || ($this->situacao === 'em_andamento' && $this->updated_at->lt(now()->subMinutes(30)));
    }

    /** @return array<string, mixed> */
    public function paraATela(): array
    {
        return [
            'id' => $this->id,
            'sentido' => $this->sentido,
            'opcao' => $this->opcao,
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
