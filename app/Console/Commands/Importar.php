<?php

namespace App\Console\Commands;

use App\Support\Importacao\Importador;
use Illuminate\Console\Command;

/**
 * Importa as empresas que já estão nos sistemas (GET empresas de cada sistema com a API
 * configurada). Primeiro mostra o plano (o que cria, o que liga, o que já existe e as
 * divergências) e só grava com a confirmação. Pode rodar quantas vezes quiser: nada duplica.
 */
class Importar extends Command
{
    protected $signature = 'ecossistema:importar {--sim : Grava sem perguntar} {--so-mostrar : Só mostra o plano, sem gravar}';

    protected $description = 'Importa as empresas dos sistemas (mostra o plano e grava com a confirmação)';

    public function handle(Importador $importador): int
    {
        $this->info('Lendo as empresas dos sistemas...');
        $previa = $importador->previa(null, null, 'Comando');
        $plano = $previa->plano;

        $this->newLine();
        $this->line('<options=bold>O que a importação faz</>');

        if ($plano['acoes'] === []) {
            $this->line('  Nada a fazer.');
        }

        foreach ($plano['acoes'] as $acao) {
            $marca = match ($acao['tipo']) {
                'criar_empresa' => '<fg=green>+ cria</>',
                'ligar' => '<fg=green>+ liga</>',
                'atualizar' => '<fg=yellow>~ atualiza</>',
                default => '<fg=gray>= já existe</>',
            };
            $this->line("  {$marca}  {$acao['descricao']}");
        }

        $this->newLine();
        $this->line('<options=bold>Divergências para conferir</>');

        if ($plano['divergencias'] === []) {
            $this->line('  Nenhuma.');
        }

        foreach ($plano['divergencias'] as $d) {
            $this->line("  <fg=yellow>!</> {$d['descricao']}");
        }

        $this->newLine();
        $this->line('Resumo: '.$importador->resumo($plano['contagens']).'.');

        if ($this->option('so-mostrar')) {
            $this->info('Só mostrei: nada foi gravado.');

            return self::SUCCESS;
        }

        if (! $this->option('sim') && ! $this->confirm('Gravar?', false)) {
            $this->info('Nada foi gravado.');

            return self::SUCCESS;
        }

        $gravada = $importador->gravar($previa, null);
        $this->info('Gravado: '.$importador->resumo($gravada->contagens).'.');

        return self::SUCCESS;
    }
}
