<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupDoEcossistema;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Restaura o backup do Ecossistema. No banco em uso, só com --confirmar=ecossistema (e com a fila e
 * o agendador parados no Coolify: veja docs/PRODUCAO.md). Com --no-banco, o teste de restauração num
 * banco à parte, sem mexer no Ecossistema. Os arquivos nunca vão por cima da pasta em uso: ficam em
 * storage/app/restauracoes/{data}.
 */
class RestaurarBackup extends Command
{
    protected $signature = 'ecossistema:restaurar
        {--snapshot=latest : O snapshot (restic snapshots --host ecossistema)}
        {--no-banco= : Restaura num banco à parte (o teste de restauração)}
        {--sem-arquivos : Só o banco}
        {--confirmar= : Para restaurar no banco em uso, repita "ecossistema"}';

    protected $description = 'Restaura o banco (e os arquivos) do Ecossistema do backup restic';

    public function handle(): int
    {
        if (! BackupDoEcossistema::configurado()) {
            $this->components->error('Defina RESTIC_REPOSITORY (e RESTIC_PASSWORD e as chaves do Backblaze).');

            return self::FAILURE;
        }

        $banco = (string) ($this->option('no-banco') ?: BackupDoEcossistema::bancoPadrao());
        $noEmUso = $banco === BackupDoEcossistema::bancoPadrao();

        if ($noEmUso && $this->option('confirmar') !== 'ecossistema') {
            $this->components->error("Isto troca o banco em uso ({$banco}) pelo do backup. Repita com --confirmar=ecossistema, ou use --no-banco=ecossistema_teste_de_restauracao para o teste.");

            return self::FAILURE;
        }

        try {
            if (! $noEmUso) {
                BackupDoEcossistema::criarBancoSeFaltar($banco);
            }

            $feito = BackupDoEcossistema::restaurar((string) $this->option('snapshot'), $banco, ! $this->option('sem-arquivos'));
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($feito as $linha) {
            $this->components->info($linha);
        }

        return self::SUCCESS;
    }
}
