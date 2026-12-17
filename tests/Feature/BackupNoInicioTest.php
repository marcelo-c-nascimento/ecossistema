<?php

use App\Models\BackupExecutado;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * O Início mostra o último backup do Ecossistema e do Conectus, com alerta quando falhou, atrasou,
 * nunca rodou, não está configurado ou o Conectus não respondeu. O do Conectus vem da API dele.
 */

beforeEach(function () {
    configurarApis();
    config(['ecossistema.backup.repositorio' => 's3:https://backblaze.test/ecossistema']);
});

function backupDoConectus(array $dados): void
{
    Http::fake(['conectus.test/api/ecossistema/v1/backup' => Http::response([
        'configurado' => true, 'horario' => '03:30', 'fuso' => 'America/Sao_Paulo', 'ultimo' => null, 'ultimo_ok_em' => null, ...$dados,
    ])]);
}

/**
 * O Início e, depois, o pedido parcial da prop adiada, como o navegador faz.
 *
 * @return array<string, array<string, mixed>>
 */
function backupsDoInicio(): array
{
    $usuario = administrador();
    $versao = null;
    test()->actingAs($usuario)->get('/')->assertInertia(function (Assert $p) use (&$versao) {
        $p->component('Inicio')->missing('backups');
        $versao = $p->toArray()['version'];
    });

    $parcial = test()->actingAs($usuario)->get('/', [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Component' => 'Inicio', 'X-Inertia-Partial-Data' => 'backups',
    ])->assertOk();

    return collect($parcial->json('props.backups'))->keyBy('sistema')->all();
}

it('shows both backups up to date without an alert', function () {
    BackupExecutado::query()->create(['iniciado_em' => now()->subHours(3), 'terminado_em' => now()->subHours(3), 'ok' => true, 'partes' => [['parte' => 'Banco', 'ok' => true, 'erro' => null]]]);
    $ok = ['em' => now()->subHours(4)->toIso8601String(), 'ok' => true, 'partes' => []];
    backupDoConectus(['ultimo' => $ok, 'ultimo_ok_em' => $ok['em']]);

    $backups = backupsDoInicio();

    expect($backups['Ecossistema'])->toMatchArray(['situacao' => 'ok', 'alerta' => false])
        ->and($backups['Ecossistema']['ultimo_em'])->not->toBeNull()
        ->and($backups['Conectus'])->toMatchArray(['situacao' => 'ok', 'alerta' => false, 'horario' => '03:30']);
});

it('alerts when the last backup failed, naming the part and the error', function () {
    BackupExecutado::query()->create(['iniciado_em' => now()->subDays(2), 'terminado_em' => now()->subDays(2), 'ok' => true, 'partes' => []]);
    BackupExecutado::query()->create(['iniciado_em' => now()->subHour(), 'terminado_em' => now()->subHour(), 'ok' => false, 'partes' => [
        ['parte' => 'Banco', 'ok' => false, 'erro' => 'pg_dump: error: connection refused'], ['parte' => 'Arquivos', 'ok' => true, 'erro' => null],
    ]]);
    $falha = ['em' => now()->subHours(2)->toIso8601String(), 'ok' => false, 'partes' => [['parte' => 'Arquivos', 'ok' => false, 'erro' => 'restic: unable to open repository']]];
    backupDoConectus(['ultimo' => $falha, 'ultimo_ok_em' => now()->subDays(1)->toIso8601String()]);

    $backups = backupsDoInicio();

    expect($backups['Ecossistema'])->toMatchArray(['situacao' => 'falhou', 'alerta' => true])
        ->and($backups['Ecossistema']['mensagem'])->toContain('Banco (pg_dump: error: connection refused)')->not->toContain('Arquivos')
        ->and($backups['Conectus'])->toMatchArray(['situacao' => 'falhou', 'alerta' => true])
        ->and($backups['Conectus']['mensagem'])->toContain('Arquivos (restic: unable to open repository)');
});

it('alerts when the last successful backup is older than the allowed delay', function () {
    BackupExecutado::query()->create(['iniciado_em' => now()->subHours(27), 'terminado_em' => now()->subHours(27), 'ok' => true, 'partes' => []]);
    $antigo = ['em' => now()->subHours(30)->toIso8601String(), 'ok' => true, 'partes' => []];
    backupDoConectus(['ultimo' => $antigo, 'ultimo_ok_em' => $antigo['em']]);

    $backups = backupsDoInicio();

    expect($backups['Ecossistema'])->toMatchArray(['situacao' => 'atrasado', 'alerta' => true])
        ->and($backups['Conectus'])->toMatchArray(['situacao' => 'atrasado', 'alerta' => true]);
});

it('alerts when a backup never ran or is not configured', function () {
    backupDoConectus(['configurado' => false]);
    expect(backupsDoInicio())
        ->Ecossistema->toMatchArray(['situacao' => 'nunca', 'alerta' => true])
        ->Conectus->toMatchArray(['situacao' => 'sem_configuracao', 'alerta' => true]);
});

it('alerts when the Ecossistema backup is not configured or the Conectus does not answer', function () {
    config(['ecossistema.backup.repositorio' => null]);
    Http::fake(['conectus.test/*' => Http::response(['erro' => ['mensagem' => 'falhou']], 500)]);
    $backups = backupsDoInicio();

    expect($backups['Ecossistema'])->toMatchArray(['situacao' => 'sem_configuracao', 'alerta' => true])
        ->and($backups['Conectus'])->toMatchArray(['situacao' => 'sem_resposta', 'alerta' => true])
        ->and($backups['Conectus']['mensagem'])->toStartWith('Não foi possível saber do backup do Conectus');
});

it('records each run of the backup command with the result of every part', function () {
    Process::fake([
        '*ecossistema.dump*' => Process::result(errorOutput: 'pg_dump: error: connection refused', exitCode: 1),
        '*' => Process::result(),
    ]);

    $this->artisan('ecossistema:backup')->assertFailed();

    $execucao = BackupExecutado::query()->sole();
    expect($execucao->ok)->toBeFalse()
        ->and(collect($execucao->partes)->pluck('ok', 'parte')->all())->toBe(['Banco' => false, 'Arquivos' => true, 'Retenção' => true]);
});
