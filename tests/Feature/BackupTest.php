<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/*
 * Backup do Ecossistema (o mesmo esquema do Conectus), com o pg_dump e o restic simulados: o banco
 * direto para o restic, a pasta storage/app e a retenção, só nos snapshots do Ecossistema.
 */

beforeEach(function () {
    config(['ecossistema.backup.repositorio' => 's3:https://backblaze.test/ecossistema']);
});

function comandoDoBackup(PendingProcess $processo): string
{
    return is_array($processo->command) ? implode(' ', $processo->command) : (string) $processo->command;
}

it('streams the database into restic, backs up storage/app and prunes only the Ecossistema snapshots', function () {
    Process::fake();

    $this->artisan('ecossistema:backup')->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p): bool => str_contains(comandoDoBackup($p), 'restic backup --stdin-from-command --stdin-filename ecossistema.dump --host ecossistema --tag ecossistema --tag banco -- pg_dump --format=custom')
        && str_contains(comandoDoBackup($p), '--dbname '.config('database.connections.pgsql.database'))
        && $p->environment['RESTIC_REPOSITORY'] === 's3:https://backblaze.test/ecossistema');
    Process::assertRan(fn (PendingProcess $p): bool => str_contains(comandoDoBackup($p), 'restic backup --host ecossistema --tag ecossistema --tag arquivos --exclude '.storage_path('app/restauracoes').' '.storage_path('app')));
    Process::assertRan(fn (PendingProcess $p): bool => str_contains(comandoDoBackup($p), 'restic forget --prune --host ecossistema --tag ecossistema,banco --tag ecossistema,arquivos --group-by host,tags --keep-daily 14 --keep-weekly 8 --keep-monthly 12'));
});

it('keeps going when one part fails and exits with 1', function () {
    Process::fake([
        '*ecossistema.dump*' => Process::result(errorOutput: 'pg_dump: error: connection refused', exitCode: 1),
        '*' => Process::result(),
    ]);

    $this->artisan('ecossistema:backup')
        ->expectsOutputToContain('pg_dump: error: connection refused')
        ->assertFailed();

    Process::assertRan(fn (PendingProcess $p): bool => str_contains(comandoDoBackup($p), '--tag arquivos'));
    Process::assertRan(fn (PendingProcess $p): bool => str_contains(comandoDoBackup($p), 'restic forget'));
});

it('does nothing without a repository and only schedules the backup when one is set', function () {
    config(['ecossistema.backup.repositorio' => null]);
    Process::fake();

    $this->artisan('ecossistema:backup')->assertFailed();
    Process::assertNothingRan();

    // O phpunit.xml não define RESTIC_REPOSITORY: o backup fica fora da agenda.
    $agendados = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command);
    expect($agendados->contains(fn (string $c) => str_contains($c, 'ecossistema:backup')))->toBeFalse();
});

it('schedules the daily backup at the configured time and time zone on the agendador', function () {
    $schedule = new Schedule;
    app()->instance(Schedule::class, $schedule);
    require base_path('routes/console.php');

    $backup = collect($schedule->events())->first(fn ($e) => str_contains((string) $e->command, 'ecossistema:backup'));

    expect($backup)->not->toBeNull()
        ->and($backup->expression)->toBe('0 4 * * *')
        ->and($backup->timezone)->toBe('America/Sao_Paulo')
        ->and($backup->withoutOverlapping)->toBeTrue()
        ->and($backup->onOneServer)->toBeTrue();
});

it('requires the confirmation to restore over the live database and pipes the restic dump into pg_restore', function () {
    Process::fake();

    $this->artisan('ecossistema:restaurar')->assertFailed();
    Process::assertNothingRan();

    $this->artisan('ecossistema:restaurar', ['--confirmar' => 'ecossistema', '--snapshot' => '1a2b3c4d', '--sem-arquivos' => true])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p): bool => str_contains(comandoDoBackup($p), "'restic' 'dump' '--host' 'ecossistema' '--tag' 'ecossistema,banco' '1a2b3c4d' '/ecossistema.dump' | 'pg_restore'")
        && str_contains(comandoDoBackup($p), "'--clean' '--if-exists' '--single-transaction'")
        && ! str_contains(comandoDoBackup($p), 'format=custom'));
});

it('restores into a separate database without confirmation and puts the files aside', function () {
    Process::fake();

    // O banco à parte já existe (o postgres de todo servidor): nada é criado no teste.
    $this->artisan('ecossistema:restaurar', ['--no-banco' => 'postgres'])
        ->expectsOutputToContain('Banco postgres restaurado do snapshot latest.')
        ->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p): bool => str_contains(comandoDoBackup($p), "| 'pg_restore'")
        && str_contains(comandoDoBackup($p), "'--dbname' 'postgres'")
        && ! str_contains(comandoDoBackup($p), "'--dbname' '".config('database.connections.pgsql.database')."'"));
    Process::assertRan(fn (PendingProcess $p): bool => str_contains(comandoDoBackup($p), 'restic restore latest --host ecossistema --tag ecossistema,arquivos --target '.storage_path('app/restauracoes/')));
});

it('refuses an odd database name in the restore test', function () {
    Process::fake();

    $this->artisan('ecossistema:restaurar', ['--no-banco' => 'outro; drop'])->assertFailed();
    Process::assertNothingRan();
});
