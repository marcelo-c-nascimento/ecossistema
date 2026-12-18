<?php

use App\Models\BackupExecutado;
use App\Models\Sistema;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * O Início mostra o último backup do Ecossistema, do Conectus e do Encorpus (o central e cada
 * clínica), com alerta quando falhou, atrasou, nunca rodou, não está configurado ou o sistema não
 * respondeu. O do Conectus e o do Encorpus vêm da API de cada um.
 */

beforeEach(function () {
    configurarApis();
    config(['ecossistema.backup.repositorio' => 's3:https://backblaze.test/ecossistema']);
});

/**
 * O GET backup do Conectus e o do Encorpus (por padrão, o do Encorpus em dia, sem clínica).
 *
 * @param  array<string, mixed>  $dados
 * @param  array<string, mixed>|null  $encorpus
 */
function backupDoConectus(array $dados, ?array $encorpus = null): void
{
    $ok = ['em' => now()->subHours(2)->toIso8601String(), 'ok' => true, 'partes' => []];

    Http::fake([
        'conectus.test/api/ecossistema/v1/backup' => Http::response([
            'configurado' => true, 'horario' => '03:30', 'fuso' => 'America/Sao_Paulo', 'ultimo' => null, 'ultimo_ok_em' => null, ...$dados,
        ]),
        'encorpus.test/ecossistema/v1/backup' => Http::response($encorpus ?? [
            'fuso' => 'America/Sao_Paulo', 'itens' => [['chave' => 'central', 'nome' => 'central', 'configurado' => true, 'horario' => '03:00', 'ultimo' => $ok, 'ultimo_ok_em' => $ok['em']]],
        ]),
    ]);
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
    Http::fake(['conectus.test/*' => Http::response(['erro' => ['mensagem' => 'falhou']], 500), 'encorpus.test/*' => Http::response(['itens' => []])]);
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

it('shows the Encorpus central and each clinic, with the same alert rule', function () {
    BackupExecutado::query()->create(['iniciado_em' => now()->subHours(3), 'terminado_em' => now()->subHours(3), 'ok' => true, 'partes' => []]);
    $ok = ['em' => now()->subHours(4)->toIso8601String(), 'ok' => true, 'partes' => []];
    $antigo = now()->subHours(40)->toIso8601String();
    $item = fn (string $chave, string $nome, ?array $ultimo, ?string $okEm): array => ['chave' => $chave, 'nome' => $nome, 'configurado' => true, 'horario' => '03:00', 'ultimo' => $ultimo, 'ultimo_ok_em' => $okEm];
    backupDoConectus(['ultimo' => $ok, 'ultimo_ok_em' => $ok['em']], ['fuso' => 'America/Sao_Paulo', 'itens' => [
        $item('central', 'central', ['em' => $ok['em'], 'ok' => false, 'partes' => [['parte' => 'banco central', 'ok' => true, 'erro' => null], ['parte' => 'retenção', 'ok' => false, 'erro' => 'repositório ocupado']]], $antigo),
        $item('aurora', 'Clínica Aurora', $ok, $ok['em']),
        $item('boreal', 'Clínica Boreal', ['em' => $antigo, 'ok' => true, 'partes' => []], $antigo),
        $item('cedro', 'Clínica Cedro', ['em' => $ok['em'], 'ok' => false, 'partes' => [['parte' => 'banco e arquivos', 'ok' => false, 'erro' => 'Banco: pg_dump: error']]], null),
        $item('duna', 'Clínica Duna', null, null),
    ]]);

    $backups = backupsDoInicio();

    expect(array_keys($backups))->toBe(['Ecossistema', 'Conectus', 'Encorpus · central', 'Encorpus · Clínica Aurora', 'Encorpus · Clínica Boreal', 'Encorpus · Clínica Cedro', 'Encorpus · Clínica Duna'])
        ->and($backups['Encorpus · central'])->toMatchArray(['chave' => 'encorpus-central', 'situacao' => 'falhou', 'alerta' => true])
        ->and($backups['Encorpus · central']['mensagem'])->toContain('retenção (repositório ocupado)')->not->toContain('banco central')
        ->and($backups['Encorpus · Clínica Aurora'])->toMatchArray(['chave' => 'encorpus-aurora', 'situacao' => 'ok', 'alerta' => false])
        ->and($backups['Encorpus · Clínica Boreal'])->toMatchArray(['situacao' => 'atrasado', 'alerta' => true])
        ->and($backups['Encorpus · Clínica Cedro'])->toMatchArray(['situacao' => 'falhou', 'alerta' => true])
        ->and($backups['Encorpus · Clínica Cedro']['mensagem'])->toContain('banco e arquivos (Banco: pg_dump: error)')
        ->and($backups['Encorpus · Clínica Duna'])->toMatchArray(['situacao' => 'nunca', 'alerta' => true])
        ->and($backups['Ecossistema']['chave'])->toBe('ecossistema');
});

it('says when the Encorpus backup is not configured', function () {
    backupDoConectus([], ['itens' => [
        ['chave' => 'central', 'nome' => 'central', 'configurado' => false, 'ultimo' => null, 'ultimo_ok_em' => null],
        ['chave' => 'aurora', 'nome' => 'Aurora', 'configurado' => false, 'ultimo' => null, 'ultimo_ok_em' => null],
    ]]);

    $backups = backupsDoInicio();

    expect($backups['Encorpus · central'])->toMatchArray(['situacao' => 'sem_configuracao', 'alerta' => true])
        ->and($backups['Encorpus · Aurora'])->toMatchArray(['situacao' => 'sem_configuracao', 'alerta' => true]);
});

it('alerts when the Encorpus does not answer about the backup', function () {
    Http::fake([
        'conectus.test/api/ecossistema/v1/backup' => Http::response(['configurado' => false]),
        'encorpus.test/ecossistema/v1/backup' => Http::response(['mensagem' => 'Endereço não encontrado.'], 404),
    ]);

    $backups = backupsDoInicio();

    expect($backups['Encorpus'])->toMatchArray(['chave' => 'encorpus', 'situacao' => 'sem_resposta', 'alerta' => true])
        ->and($backups['Encorpus']['mensagem'])->toStartWith('Não foi possível saber do backup do Encorpus: ')
        ->and($backups)->not->toHaveKey('Encorpus · central');
});

it('lists every registered system by the same contract: a new one shows up alone, one without the API keeps an alert, services stay out', function () {
    backupDoConectus(['ultimo' => null]);
    $ok = ['em' => now()->subHours(1)->toIso8601String(), 'ok' => true, 'partes' => []];
    Sistema::query()->create(['codigo' => 'novo', 'nome' => 'Sistema Novo', 'e_sistema' => true, 'endereco_da_api' => 'http://novo.test/api/v1', 'segredo_da_api' => 'segredo-de-teste-do-novo']);
    Sistema::query()->create(['codigo' => 'sem-api', 'nome' => 'Sem Conexão', 'e_sistema' => true]);
    Http::fake(['novo.test/api/v1/backup' => Http::response(['configurado' => true, 'horario' => '02:00', 'ultimo' => $ok, 'ultimo_ok_em' => $ok['em']])]);

    $backups = backupsDoInicio();

    expect($backups['Sistema Novo'])->toMatchArray(['chave' => 'novo', 'situacao' => 'ok', 'alerta' => false, 'horario' => '02:00'])
        ->and($backups['Sem Conexão'])->toMatchArray(['chave' => 'sem-api', 'situacao' => 'sem_resposta', 'alerta' => true])
        ->and($backups['Sem Conexão']['mensagem'])->toContain('não tem o endereço e o segredo da API')
        ->and($backups)->not->toHaveKeys(['Suporte', 'Enfeites']);
});
