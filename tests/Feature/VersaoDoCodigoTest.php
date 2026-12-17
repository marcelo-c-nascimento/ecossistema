<?php

use App\Support\VersaoDoCodigo;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/*
 * A versão do código em execução: o git describe (com .git), o arquivo VERSAO do build ou
 * "desconhecida"; em cache curto. O git de verdade nunca roda aqui (Process::fake).
 */

beforeEach(function () {
    $this->pasta = storage_path('framework/testing/versao-'.uniqid());
    File::ensureDirectoryExists($this->pasta);
});

afterEach(function () {
    File::deleteDirectory($this->pasta);
});

it('uses git describe when there is a .git folder', function () {
    File::ensureDirectoryExists($this->pasta.'/.git');
    File::put($this->pasta.'/VERSAO', "v0.4\n");
    Process::fake(['*' => Process::result("v0.5.0-3-gabc1234-dirty\n")]);

    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe('v0.5.0-3-gabc1234-dirty');

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['git', '-c', 'safe.directory='.$this->pasta, 'describe', '--tags', '--always', '--dirty']
        && $p->path === $this->pasta && $p->timeout === VersaoDoCodigo::SEGUNDOS_DO_GIT);
});

it('uses git describe when .git is a file (worktree)', function () {
    File::put($this->pasta.'/.git', 'gitdir: /outro/lugar');
    Process::fake(['*' => Process::result('abc1234')]);

    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe('abc1234');
});

it('falls back to the VERSAO file when git fails', function () {
    File::ensureDirectoryExists($this->pasta.'/.git');
    File::put($this->pasta.'/VERSAO', "  v0.6.1-2-gdef5678\nsegunda linha\n");
    Process::fake(['*' => Process::result(errorOutput: 'fatal: not a git repository', exitCode: 128)]);

    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe('v0.6.1-2-gdef5678');
});

it('reads the VERSAO file without running git when there is no .git', function () {
    File::put($this->pasta.'/VERSAO', "v0.6.1\n");
    Process::fake();

    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe('v0.6.1');
    Process::assertNothingRan();
});

it('answers "desconhecida" without .git and without a usable VERSAO file', function () {
    Process::fake();
    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe(VersaoDoCodigo::DESCONHECIDA);

    File::put($this->pasta.'/VERSAO', "  \n");
    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe(VersaoDoCodigo::DESCONHECIDA);
});

it('keeps the version in a short cache instead of running git on every call', function () {
    File::ensureDirectoryExists($this->pasta.'/.git');
    Process::fake(['*' => Process::result('v1.0.0')]);
    $versao = new VersaoDoCodigo($this->pasta);

    expect($versao->atual())->toBe('v1.0.0')->and($versao->atual())->toBe('v1.0.0');
    Process::assertRanTimes(fn () => true, 1);

    $this->travel(VersaoDoCodigo::SEGUNDOS_NO_CACHE + 1)->seconds();
    $versao->atual();
    Process::assertRanTimes(fn () => true, 2);
});

it('shows the running Ecossistema version on every screen', function () {
    File::put($this->pasta.'/VERSAO', "v0.3.0-4-gabcdef0\n");
    app()->bind(VersaoDoCodigo::class, fn () => new VersaoDoCodigo($this->pasta));

    $this->actingAs(suporte())->get('/empresas')->assertInertia(fn ($p) => $p->where('versao', 'v0.3.0-4-gabcdef0'));
});
