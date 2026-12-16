<?php

namespace App\Support\Cadastros;

use App\Enums\EspecieDoItem;
use App\Models\AreaDeAtuacao;
use App\Models\ItemConfiguravel;
use App\Models\Sistema;
use App\Models\TipoDeEmpresa;
use App\Models\ValorConfigurado;
use App\Support\Configuracao\ValorDoItem;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A carga inicial do Ecossistema (database/carga/carga-inicial.php): os sistemas, os itens que
 * cada um declara, os tipos de empresa e as áreas, com os valores que estavam fixos no código.
 * Só cria o que falta: o que a equipe já editou ou excluiu de um item que existe fica como está.
 */
class CargaInicial
{
    public static function arquivo(): string
    {
        return database_path('carga/carga-inicial.php');
    }

    /**
     * @return array{sistemas: list<array<string, mixed>>, itens: array<string, list<array<string, mixed>>>, tipos: list<array<string, mixed>>}
     */
    public static function dados(): array
    {
        $dados = require self::arquivo();

        if (! is_array($dados) || ! isset($dados['sistemas'], $dados['itens'], $dados['tipos'])) {
            throw new RuntimeException('A carga inicial não tem o formato esperado.');
        }

        return $dados;
    }

    public static function aplicar(): void
    {
        $dados = self::dados();

        DB::transaction(function () use ($dados) {
            /** @var array<string, Sistema> $sistemas */
            $sistemas = [];

            foreach ($dados['sistemas'] as $s) {
                $sistemas[$s['codigo']] = Sistema::query()->firstOrCreate(['codigo' => $s['codigo']], [
                    'nome' => $s['nome'],
                    'descricao' => $s['descricao'] ?? null,
                    'e_sistema' => (bool) ($s['sistema'] ?? false),
                    'e_subsistema' => (bool) ($s['subsistema'] ?? false),
                    'e_servico' => (bool) ($s['servico'] ?? false),
                ]);
            }

            foreach ($dados['sistemas'] as $s) {
                $ids = array_map(fn (string $c) => $sistemas[$c]->id, $s['liga_em'] ?? []);
                $sistemas[$s['codigo']]->ligaEm()->syncWithoutDetaching($ids);
            }

            /** @var array<string, array<string, ItemConfiguravel>> $itens */
            $itens = [];

            foreach ($dados['itens'] as $codigo => $declarados) {
                foreach ($declarados as $ordem => $i) {
                    $especie = EspecieDoItem::from($i['especie']);

                    $itens[$codigo][$i['chave']] = ItemConfiguravel::query()->firstOrCreate(
                        ['sistema_id' => $sistemas[$codigo]->id, 'chave' => $i['chave']],
                        [
                            'rotulo' => $i['rotulo'],
                            'grupo' => $i['grupo'] ?? null,
                            'especie' => $especie,
                            'padrao' => ValorDoItem::normalizar($especie, $i['padrao'] ?? ValorDoItem::vazio($especie), "padrao.{$i['chave']}"),
                            'ajuda' => $i['ajuda'] ?? null,
                            'empresa_ajusta' => (bool) ($i['empresa_ajusta'] ?? false),
                            'ordem' => ($ordem + 1) * 10,
                        ],
                    );
                }
            }

            foreach ($dados['tipos'] as $t) {
                $tipo = TipoDeEmpresa::query()->firstOrCreate(['codigo' => $t['codigo']], [
                    'nome' => $t['nome'],
                    'descricao' => $t['descricao'] ?? null,
                ]);

                self::valores($itens, $t['valores'] ?? [], ['tipo_de_empresa_id' => $tipo->id]);

                foreach ($t['areas'] ?? [] as $a) {
                    $area = AreaDeAtuacao::query()->firstOrCreate(
                        ['tipo_de_empresa_id' => $tipo->id, 'nome' => $a['nome']],
                        ['descricao' => $a['descricao'] ?? null],
                    );

                    self::valores($itens, $a['valores'] ?? [], ['area_de_atuacao_id' => $area->id]);
                }
            }
        });
    }

    /**
     * @param  array<string, array<string, ItemConfiguravel>>  $itens
     * @param  array<string, array<string, mixed>>  $valores  por código de sistema e chave
     * @param  array<string, int>  $dono
     */
    private static function valores(array $itens, array $valores, array $dono): void
    {
        foreach ($valores as $codigo => $porChave) {
            foreach ($porChave as $chave => $valor) {
                $item = $itens[$codigo][$chave] ?? throw new RuntimeException("Carga inicial: o item {$codigo}.{$chave} não foi declarado.");

                // O item pode ter sido criado antes (por outra carga): só grava se não houver valor.
                ValorConfigurado::query()->firstOrCreate(
                    ['item_configuravel_id' => $item->id, 'tipo_de_empresa_id' => null, 'area_de_atuacao_id' => null, 'empresa_id' => null, ...$dono],
                    ['valor' => ValorDoItem::normalizar($item->especie, $valor, "{$codigo}.{$chave}")],
                );
            }
        }
    }
}
