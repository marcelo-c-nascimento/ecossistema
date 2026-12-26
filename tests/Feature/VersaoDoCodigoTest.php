<?php

use App\Support\VersaoDoCodigo;
use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

/*
 * A versão do código em execução, sempre só o número X.Y.Z: o arquivo VERSAO (no Ecossistema, o do
 * repositório), senão a última tag do git sem o sufixo do commit, senão "desconhecida"; em cache
 * curto. O git de verdade nunca roda aqui (Process::fake).
 */

beforeEach(function () {
    $this->pasta = storage_path('framework/testing/versao-'.uniqid());
    File::ensureDirectoryExists($this->pasta);
});

afterEach(function () {
    File::deleteDirectory($this->pasta);
});

it('keeps only the number of a version text, never the commit code', function (mixed $texto, ?string $numero) {
    expect(VersaoDoCodigo::numerica($texto))->toBe($numero);
})->with([
    ['0.4.0', '0.4.0'],
    ["v0.47.0-55-g44dfd83-dirty\n", '0.47.0'],
    ['v1.2.3', '1.2.3'],
    ['v0.4.0+build', '0.4.0'],
    ['abc1234', null],
    ['v0.9', null],
    ['1.2.3.4', null],
    ['', null],
    [null, null],
]);

it('the Ecossistema has its own number in the VERSAO file of the repository', function () {
    // O número sobe a cada publicação (a tag tem de ser igual): aqui, só que é uma versão válida.
    expect(VersaoDoCodigo::numerica(File::get(base_path(VersaoDoCodigo::ARQUIVO))))->toMatch('/^\d+\.\d+\.\d+$/');
});

it('uses the VERSAO file first, without running git', function () {
    File::ensureDirectoryExists($this->pasta.'/.git');
    File::put($this->pasta.'/VERSAO', "  v0.6.1-2-gdef5678\nsegunda linha\n");
    Process::fake();

    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe('0.6.1');
    Process::assertNothingRan();
});

it('without the file, uses the last version tag of git, without the commits after it', function () {
    File::ensureDirectoryExists($this->pasta.'/.git');
    Process::fake(['*' => Process::result("v0.5.0\n")]);

    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe('0.5.0');

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['git', '-c', 'safe.directory='.$this->pasta, 'describe', '--tags', '--abbrev=0', '--match', 'v[0-9]*']
        && $p->path === $this->pasta && $p->timeout === VersaoDoCodigo::SEGUNDOS_DO_GIT);
});

it('uses git also when .git is a file (worktree), and the 0.0.0 of a build without tag does not count', function () {
    File::put($this->pasta.'/.git', 'gitdir: /outro/lugar');
    File::put($this->pasta.'/VERSAO', "0.0.0\n");
    Process::fake(['*' => Process::result('v0.3.2')]);

    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe('0.3.2');
});

it('answers "desconhecida" without a usable file nor a version tag', function () {
    Process::fake();
    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe(VersaoDoCodigo::DESCONHECIDA);

    File::put($this->pasta.'/VERSAO', "abc1234\n");
    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe(VersaoDoCodigo::DESCONHECIDA);

    // Só um código de commit (sem tag nenhuma) também não é versão.
    File::delete($this->pasta.'/VERSAO');
    File::ensureDirectoryExists($this->pasta.'/.git');
    Process::fake(['*' => Process::result(errorOutput: 'fatal: No names found', exitCode: 128)]);
    expect((new VersaoDoCodigo($this->pasta))->descobrir())->toBe(VersaoDoCodigo::DESCONHECIDA);
});

it('keeps the version in a short cache instead of running git on every call', function () {
    File::ensureDirectoryExists($this->pasta.'/.git');
    Process::fake(['*' => Process::result('v1.0.0')]);
    $versao = new VersaoDoCodigo($this->pasta);

    expect($versao->atual())->toBe('1.0.0')->and($versao->atual())->toBe('1.0.0');
    Process::assertRanTimes(fn () => true, 1);

    $this->travel(VersaoDoCodigo::SEGUNDOS_NO_CACHE + 1)->seconds();
    $versao->atual();
    Process::assertRanTimes(fn () => true, 2);
});

it('shows the running Ecossistema version on every screen, only the number', function () {
    File::put($this->pasta.'/VERSAO', "v0.3.0-4-gabcdef0\n");
    app()->bind(VersaoDoCodigo::class, fn () => new VersaoDoCodigo($this->pasta));

    $this->actingAs(suporte())->get('/empresas')->assertInertia(fn ($p) => $p->where('versao', '0.3.0'));
});

it('shows only the number of the version a system reported, also the one read before with the commit code', function () {
    configurarApis();
    $encorpus = sistemaDaCarga('encorpus');
    Http::fake(['encorpus.test/*' => Http::response(['sistema' => 'encorpus', 'versao' => 'v0.47.0-55-g44dfd83', 'modulos' => [], 'servicos' => [], 'subsistemas' => []])]);
    $admin = administrador();

    $this->actingAs($admin)->post("/sistemas/{$encorpus->id}/conexao/testar")->assertSessionHas('toast.message', 'Encorpus respondeu (versão 0.47.0).');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/estado'));

    $this->actingAs($admin)->get("/sistemas/{$encorpus->id}")->assertInertia(fn ($p) => $p->where('sistema.estado.versao', '0.47.0'));
});
