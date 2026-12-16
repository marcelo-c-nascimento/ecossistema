<?php

namespace App\Support\Cadastros;

use App\Models\ModuloDoSistema;
use App\Models\Sistema;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A carga inicial do Ecossistema (database/carga/carga-inicial.php): os sistemas e os módulos de
 * cada um. Só cria o que falta: o que a equipe já editou ou excluiu de um item que existe fica
 * como está.
 */
class CargaInicial
{
    public static function arquivo(): string
    {
        return database_path('carga/carga-inicial.php');
    }

    /**
     * @return array{sistemas: list<array<string, mixed>>, modulos: array<string, list<array<string, mixed>>>}
     */
    public static function dados(): array
    {
        $dados = require self::arquivo();

        if (! is_array($dados) || ! isset($dados['sistemas'], $dados['modulos'])) {
            throw new RuntimeException('A carga inicial não tem o formato esperado.');
        }

        return $dados;
    }

    /**
     * @param  bool  $completarCamposNovos  os sistemas que já existiam (da carga da Etapa 1) ganham os campos novos da carga (só na migration da Etapa 2)
     */
    public static function aplicar(bool $completarCamposNovos = false): void
    {
        $dados = self::dados();

        DB::transaction(function () use ($dados, $completarCamposNovos) {
            /** @var array<string, Sistema> $sistemas */
            $sistemas = [];

            foreach ($dados['sistemas'] as $s) {
                $sistema = Sistema::query()->firstOrCreate(['codigo' => $s['codigo']], [
                    'nome' => $s['nome'],
                    'descricao' => $s['descricao'] ?? null,
                    'e_sistema' => (bool) ($s['sistema'] ?? false),
                    'e_subsistema' => (bool) ($s['subsistema'] ?? false),
                    'e_servico' => (bool) ($s['servico'] ?? false),
                    'pede_administrador' => (bool) ($s['pede_administrador'] ?? false),
                ]);

                if ($completarCamposNovos && ! $sistema->wasRecentlyCreated) {
                    $sistema->update(['pede_administrador' => (bool) ($s['pede_administrador'] ?? false)]);
                }

                $sistemas[$s['codigo']] = $sistema;
            }

            foreach ($dados['sistemas'] as $s) {
                $ids = array_map(fn (string $c) => $sistemas[$c]->id, $s['liga_em'] ?? []);
                $sistemas[$s['codigo']]->ligaEm()->syncWithoutDetaching($ids);
            }

            foreach ($dados['modulos'] as $codigo => $modulos) {
                $sistema = $sistemas[$codigo] ?? throw new RuntimeException("Carga inicial: o sistema {$codigo} não foi declarado.");

                foreach ($modulos as $ordem => $m) {
                    ModuloDoSistema::query()->firstOrCreate(
                        ['sistema_id' => $sistema->id, 'chave' => $m['chave']],
                        ['nome' => $m['nome'], 'descricao' => $m['descricao'] ?? null, 'ordem' => ($ordem + 1) * 10],
                    );
                }
            }
        });
    }
}
