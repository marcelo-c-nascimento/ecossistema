<?php

use App\Enums\SituacaoDaAtivacao;
use App\Models\Contratacao;
use App\Models\DivergenciaDaImportacao;
use App\Models\Empresa;
use App\Models\GrupoDeEmpresas;
use App\Models\Importacao;
use App\Models\Registro;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => configurarApis());

/**
 * O que o Encorpus e o Conectus devolvem em GET empresas:
 * - Encorpus: Spazio (grupo "Rede Spazio", Conectus "spazio-cnx", suporte e enfeites ligados) e
 *   Vida (conexão do Conectus para uma empresa que o Conectus não tem);
 * - Conectus: spazio-cnx (da Spazio, com nome um pouco diferente), "Loja Bela" (sozinha) e
 *   "Órfã" (ligada a uma clínica que o Encorpus não tem).
 */
function apisComEmpresas(bool $conectusFora = false): void
{
    Http::fake(function (Request $r) use ($conectusFora) {
        if (str_starts_with($r->url(), 'http://encorpus.test/ecossistema/v1/empresas')) {
            return Http::response(['empresas' => [
                empresaDaApi('spazio', 'Spazio Pilates', [
                    'grupo' => 'Rede Spazio', 'cidade' => 'Curitiba', 'uf' => 'pr',
                    'servicos' => ['suporte' => true, 'enfeites' => true],
                    'subsistemas' => ['conectus' => ['ligado' => true, 'empresa' => 'spazio-cnx', 'ativa' => true]],
                ]),
                empresaDaApi('vida', 'Clínica Vida', [
                    'subsistemas' => ['conectus' => ['ligado' => true, 'empresa' => 'nao-existe', 'ativa' => false]],
                ]),
            ]]);
        }

        if (str_starts_with($r->url(), 'http://conectus.test/api/ecossistema/v1/empresas')) {
            return $conectusFora
                ? Http::response(['mensagem' => 'Fora do ar.'], 503)
                : Http::response(['empresas' => [
                    empresaDaApi('spazio-cnx', 'Spazio  Pilates Ltda', ['ligacoes' => [['sistema' => 'encorpus', 'identificador_externo' => 'spazio', 'ativa' => true, 'principal' => true]]]),
                    empresaDaApi('loja-bela', 'Loja Bela', ['modulos' => ['cupons' => false, 'catalogo' => true]]),
                    empresaDaApi('orfa', 'Órfã', ['ligacoes' => [['sistema' => 'encorpus', 'identificador_externo' => 'sumiu', 'ativa' => true, 'principal' => true]]]),
                ]]);
        }

        return Http::response(['mensagem' => 'Desconhecido.'], 404);
    });
}

it('shows the plan first and writes nothing without the confirmation', function () {
    apisComEmpresas();
    $antes = [Empresa::query()->count(), Contratacao::query()->count(), GrupoDeEmpresas::query()->count(), Registro::query()->count()];

    $this->artisan('ecossistema:importar', ['--so-mostrar' => true])
        ->expectsOutputToContain('Cria a empresa 0001 Spazio Pilates (grupo Rede Spazio) a partir de Encorpus spazio.')
        ->expectsOutputToContain('Só mostrei: nada foi gravado.')
        ->assertSuccessful();

    $this->artisan('ecossistema:importar')->expectsConfirmation('Gravar?', 'no')->expectsOutputToContain('Nada foi gravado.')->assertSuccessful();

    expect([Empresa::query()->count(), Contratacao::query()->count(), GrupoDeEmpresas::query()->count(), Registro::query()->count()])->toBe($antes)
        ->and(DivergenciaDaImportacao::query()->count())->toBe(0)
        ->and(Importacao::query()->where('situacao', 'gravada')->count())->toBe(0);
});

it('imports clinics, groups, the Conectus inside, the services and the lone Conectus companies, all linked the old way', function () {
    apisComEmpresas();

    $this->artisan('ecossistema:importar', ['--sim' => true])->assertSuccessful();

    $spazio = Empresa::query()->where('nome', 'Spazio Pilates')->firstOrFail();
    $principal = Contratacao::query()->where('empresa_id', $spazio->id)->whereNull('dentro_de_id')->with('dentro.sistema')->firstOrFail();

    expect($spazio->codigo)->toBe('0001')
        ->and($spazio->grupo?->nome)->toBe('Rede Spazio')
        ->and($spazio->uf)->toBe('PR')
        ->and($principal->identificador)->toBe('spazio')
        ->and($principal->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Antiga)
        ->and($principal->dentro->mapWithKeys(fn ($c) => [$c->sistema->codigo => $c->identificador])->sortKeys()->all())
        ->toBe(['conectus' => 'spazio-cnx', 'enfeites' => null, 'suporte' => null]);

    // A conexão inativa entra desligada; a empresa do Conectus sozinha vira empresa com o Conectus.
    $vida = Empresa::query()->where('nome', 'Clínica Vida')->firstOrFail();
    expect(Contratacao::query()->where('empresa_id', $vida->id)->where('identificador', 'nao-existe')->value('ligado'))->toBeFalse();

    $bela = Empresa::query()->where('nome', 'Loja Bela')->firstOrFail();
    $doConectus = Contratacao::query()->where('empresa_id', $bela->id)->firstOrFail();
    expect($doConectus->sistema->codigo)->toBe('conectus')
        ->and($doConectus->dentro_de_id)->toBeNull()
        ->and($doConectus->identificador)->toBe('loja-bela')
        ->and($doConectus->modulos)->toBe(['cupons' => false]);

    // Divergências: nome diferente, conexão para empresa que o Conectus não tem, conexão inativa e ligação para clínica que não existe.
    $tipos = DivergenciaDaImportacao::query()->pluck('tipo')->all();
    expect($tipos)->toContain('nome_diferente', 'conexao_sem_empresa', 'conexao_inativa', 'ligacao_sem_empresa')
        ->and(Empresa::query()->orderBy('codigo')->pluck('codigo')->all())->toBe(['0001', '0002', '0003', '0004'])
        ->and(Registro::query()->where('acao', 'importacao.empresa_criada')->count())->toBe(4)
        ->and(Registro::query()->where('acao', 'importacao.gravada')->exists())->toBeTrue();
});

it('can run again without duplicating anything nor repeating open divergences', function () {
    apisComEmpresas();
    $this->artisan('ecossistema:importar', ['--sim' => true])->assertSuccessful();
    $antes = [Empresa::query()->count(), Contratacao::query()->count(), DivergenciaDaImportacao::query()->count()];

    $this->artisan('ecossistema:importar', ['--sim' => true])->expectsOutputToContain('0 empresa(s) nova(s), 0 ligação(ões) nova(s)')->assertSuccessful();

    expect([Empresa::query()->count(), Contratacao::query()->count(), DivergenciaDaImportacao::query()->count()])->toBe($antes);
});

it('matches an existing company by the name and lists it for checking, filling the identifier', function () {
    apisComEmpresas();
    $existente = Empresa::factory()->create(['nome' => 'SPAZIO pilates']);
    $semIdentificador = Contratacao::query()->create(['empresa_id' => $existente->id, 'sistema_id' => sistemaDaCarga('encorpus')->id, 'ligado' => true]);

    $this->artisan('ecossistema:importar', ['--sim' => true])->assertSuccessful();

    expect(Empresa::query()->where('nome', 'like', '%pilates%')->count())->toBe(1)
        ->and($semIdentificador->fresh()->identificador)->toBe('spazio')
        ->and($semIdentificador->fresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Antiga)
        ->and(DivergenciaDaImportacao::query()->where('tipo', 'casada_pelo_nome')->where('empresa_id', $existente->id)->exists())->toBeTrue();
});

it('records a system that did not answer as a divergence and still imports the others', function () {
    apisComEmpresas(conectusFora: true);

    $this->artisan('ecossistema:importar', ['--sim' => true])->assertSuccessful();

    expect(DivergenciaDaImportacao::query()->where('tipo', 'sem_resposta')->where('sistema', 'conectus')->exists())->toBeTrue()
        ->and(Empresa::query()->where('nome', 'Spazio Pilates')->exists())->toBeTrue()
        ->and(Empresa::query()->where('nome', 'Loja Bela')->exists())->toBeFalse();
});

it('previews and writes from the screen, and only the administrator runs and checks; support sees', function () {
    apisComEmpresas();
    $admin = administrador();
    $suporte = suporte();

    $this->actingAs($suporte)->post('/importacao/previa')->assertForbidden();
    $this->actingAs($admin)->post('/importacao/previa')->assertRedirect('/importacao');
    $previa = Importacao::query()->latest('id')->firstOrFail();
    expect($previa->situacao)->toBe('previa')->and(Empresa::query()->count())->toBe(0);

    $this->actingAs($suporte)->get('/importacao')->assertOk()->assertInertia(fn ($p) => $p->component('Importacao')
        ->where('previa.id', $previa->id)->where('previa.contagens.empresas_novas', 4)->where('ultima', null));
    $this->actingAs($suporte)->post("/importacao/{$previa->id}/gravar")->assertForbidden();

    $this->actingAs($admin)->post("/importacao/{$previa->id}/gravar")->assertRedirect('/importacao');
    expect($previa->fresh()->situacao)->toBe('gravada')->and(Empresa::query()->count())->toBe(4);

    // A prévia gravada não grava de novo.
    $this->actingAs($admin)->post("/importacao/{$previa->id}/gravar")->assertSessionHasErrors('importacao');

    $divergencia = DivergenciaDaImportacao::query()->firstOrFail();
    $this->actingAs($suporte)->put("/importacao/divergencias/{$divergencia->id}/conferida")->assertForbidden();
    $this->actingAs($admin)->put("/importacao/divergencias/{$divergencia->id}/conferida")->assertSessionHasNoErrors();
    expect($divergencia->fresh()->conferida_em)->not->toBeNull()->and($divergencia->fresh()->conferida_por_id)->toBe($admin->id);

    $this->actingAs($admin)->get('/importacao')->assertInertia(fn ($p) => $p->where('ultima.id', $previa->id)->where('previa', null)
        ->where('abertas', DivergenciaDaImportacao::query()->whereNull('conferida_em')->count()));
    $this->actingAs($admin)->get('/importacao?ver=todas&ordenar=tipo')->assertInertia(fn ($p) => $p->where('filtro', 'todas')->where('lista.ordenar', 'tipo'));
});

it('matches the host connection by the external identifier of the link, not only by the company code', function () {
    Http::fake(function (Request $r) {
        if (str_starts_with($r->url(), 'http://encorpus.test/ecossistema/v1/empresas')) {
            return Http::response(['empresas' => [
                empresaDaApi('aurora', 'Clínica Aurora', ['subsistemas' => ['conectus' => ['ligado' => true, 'empresa' => 'aurora-externo', 'ativa' => true]]]),
            ]]);
        }

        return Http::response(['empresas' => [
            empresaDaApi('aurora-no-conectus', 'Clínica Aurora', ['ligacoes' => [['sistema' => 'encorpus', 'identificador_externo' => 'aurora-externo', 'ativa' => true, 'principal' => true]]]),
        ]]);
    });

    $this->artisan('ecossistema:importar', ['--sim' => true])->assertSuccessful();

    expect(Empresa::query()->count())->toBe(1)
        ->and(Contratacao::query()->whereHas('sistema', fn ($q) => $q->where('codigo', 'conectus'))->value('identificador'))->toBe('aurora-no-conectus')
        ->and(DivergenciaDaImportacao::query()->pluck('descricao')->all())->toBe([]);
});
