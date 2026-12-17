<?php

namespace App\Console\Commands;

use App\Models\BackupExecutado;
use App\Support\Backup\BackupDoEcossistema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * O backup do banco e de storage/app para o repositório restic (RESTIC_REPOSITORY), com a retenção
 * no fim. Uma parte que falha não impede as outras; o comando termina com 1 e o erro vai ao log.
 * Cada execução fica gravada (BackupExecutado): o Início mostra a última e avisa quando falhou
 * ou atrasou.
 */
class FazerBackup extends Command
{
    protected $signature = 'ecossistema:backup {--sem-retencao : Não aplica a retenção no fim}';

    protected $description = 'Faz o backup do banco e dos arquivos do Ecossistema (restic, no Backblaze)';

    public function handle(): int
    {
        if (! BackupDoEcossistema::configurado()) {
            $this->components->error('Defina RESTIC_REPOSITORY (e RESTIC_PASSWORD e as chaves do Backblaze) nas variáveis do Coolify.');

            return self::FAILURE;
        }

        $inicio = now()->toImmutable();
        $partes = ['Banco' => BackupDoEcossistema::doBanco(), 'Arquivos' => BackupDoEcossistema::dosArquivos()];

        if (! $this->option('sem-retencao')) {
            $partes['Retenção'] = BackupDoEcossistema::aplicarRetencao();
        }

        BackupExecutado::registrar($inicio, $partes);
        $falhou = false;

        foreach ($partes as $parte => $resultado) {
            if ($resultado['ok']) {
                $this->components->info("{$parte}: ok.");

                continue;
            }

            $falhou = true;
            $this->components->error("{$parte}: {$resultado['erro']}");
            Log::error("Backup do Ecossistema: {$parte} falhou.", ['erro' => $resultado['erro']]);
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}
