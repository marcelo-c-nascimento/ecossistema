<?php

use App\Support\Backup\BackupDoEcossistema;
use Illuminate\Support\Facades\Schedule;

// Backup (o mesmo esquema do Conectus): o banco e storage/app para o restic no Backblaze, às 4h no
// fuso do backup, só com RESTIC_REPOSITORY definido. Roda no papel agendador do compose de produção.
if (BackupDoEcossistema::configurado()) {
    Schedule::command('ecossistema:backup')
        ->dailyAt((string) config('ecossistema.backup.horario', '04:00'))
        ->timezone((string) config('ecossistema.backup.fuso', 'America/Sao_Paulo'))
        ->withoutOverlapping(6 * 60)
        ->onOneServer();
}
