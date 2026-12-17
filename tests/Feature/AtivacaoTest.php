<?php

use App\Enums\SituacaoDaAtivacao;
use App\Enums\SituacaoDaEmpresa;
use App\Models\Ativacao;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\Registro;
use App\Support\Integracao\Ativador;
use App\Support\Integracao\FalhaNoSistema;
use App\Support\Integracao\Provisionamento;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    configurarApis();
    Sleep::fake();
    $GLOBALS['conexaoNoEncorpus'] = [];
    $GLOBALS['empresaNoConectus'] = [];
    // As ligações da empresa alfa-cnx no Conectus (GET empresas/alfa-cnx): nenhuma, por padrão.
    $GLOBALS['ligacoesNoConectus'] = [];
});

/** A assinatura que o sistema confere, refeita a partir do pedido. */
function assinaturaConfere(Request $r, string $segredo): bool
{
    $timestamp = $r->header('X-Ecossistema-Timestamp')[0] ?? '';

    return ($r->header('X-Ecossistema-Assinatura')[0] ?? '') === 'sha256='.hash_hmac('sha256', $timestamp.'.'.$r->body(), $segredo);
}

/**
 * Uma empresa com o Encorpus (e, se pedido, o Conectus dentro dele).
 *
 * @return array{0: Empresa, 1: Contratacao, 2: Contratacao|null}
 */
function empresaComEncorpus(bool $encorpusAtivado = false, bool $comConectus = false): array
{
    $empresa = Empresa::factory()->create(['nome' => 'Clínica Alfa']);
    $encorpus = Contratacao::query()->create([
        'empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('encorpus')->id, 'identificador' => 'alfa', 'ligado' => true,
        'situacao_da_ativacao' => $encorpusAtivado ? SituacaoDaAtivacao::Ativada : SituacaoDaAtivacao::NaoAtivada,
    ]);
    $conectus = $comConectus ? Contratacao::query()->create([
        'empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('conectus')->id, 'dentro_de_id' => $encorpus->id,
        'identificador' => 'alfa-cnx', 'ligado' => true,
    ]) : null;

    return [$empresa, $encorpus, $conectus];
}

/**
 * Os caminhos que falham nos sistemas de mentira (mudam no meio do teste, sem registrar outro fake).
 *
 * @param  list<string>  $caminhos
 */
function falharCaminhos(array $caminhos): void
{
    $GLOBALS['caminhosQueFalham'] = $caminhos;
}

/**
 * O Encorpus e o Conectus de mentira: respondem como o contrato. $falhar é o caminho que falha.
 *
 * @param  list<string>  $falhar
 */
function sistemasDeMentira(array $falhar = []): void
{
    $consultas = 0;
    falharCaminhos($falhar);

    Http::fake(function (Request $r) use (&$consultas) {
        $caminho = parse_url($r->url(), PHP_URL_PATH);
        $chave = $r->method().' '.$caminho;

        foreach ($GLOBALS['caminhosQueFalham'] as $f) {
            if ($chave === $f) {
                return Http::response(['mensagem' => 'O sistema caiu.'], 500);
            }
        }

        return match (true) {
            $chave === 'PUT /ecossistema/v1/empresas/alfa' => Http::response(empresaDaApi('alfa', 'Clínica Alfa', ['situacao' => 'em_criacao']), 201),
            $chave === 'GET /ecossistema/v1/empresas/alfa' => Http::response(empresaDaApi('alfa', 'Clínica Alfa', ['situacao' => ++$consultas === 1 ? 'em_criacao' : 'ativa', 'subsistemas' => $GLOBALS['conexaoNoEncorpus']])),
            $chave === 'PUT /api/ecossistema/v1/empresas/alfa-cnx' => Http::response(empresaDaApi('alfa-cnx', 'Clínica Alfa', $GLOBALS['empresaNoConectus'])),
            $chave === 'GET /api/ecossistema/v1/empresas/alfa-cnx' => Http::response(empresaDaApi('alfa-cnx', 'Clínica Alfa', ['ligacoes' => $GLOBALS['ligacoesNoConectus']])),
            $chave === 'PUT /api/ecossistema/v1/empresas/alfa-cnx/ligacoes/encorpus-demonstracao' => Http::response([
                'ligacao' => ['sistema' => 'encorpus-demonstracao', 'identificador_externo' => 'demonstracao', 'ativa' => true, 'principal' => true],
                'credenciais' => null,
            ]),
            $chave === 'PUT /api/ecossistema/v1/empresas/alfa-cnx/ligacoes/encorpus' => Http::response([
                'ligacao' => ['sistema' => 'encorpus', 'identificador_externo' => 'alfa', 'ativa' => true, 'principal' => true],
                'credenciais' => $r->data()['gerar_credenciais'] ?? false ? ['token' => 'cnx_token_secreto_123', 'segredo_dos_avisos' => 'whsec_segredo_secreto_456'] : null,
            ]),
            $chave === 'PUT /ecossistema/v1/empresas/alfa/conectus' => Http::response(empresaDaApi('alfa', 'Clínica Alfa')),
            $chave === 'POST /ecossistema/v1/empresas/alfa/conectus/testar' => Http::response(['ok' => true, 'mensagem' => 'Conectou.']),
            $chave === 'POST /ecossistema/v1/empresas/alfa/conectus/sincronizar' => Http::response(['ok' => true]),
            $r->method() === 'DELETE' => Http::response([], 200),
            default => Http::response(['mensagem' => "Rota de teste desconhecida: {$chave}"], 404),
        };
    });
}

it('activates a main system in one step: creates, waits for the creation and checks, signing every call', function () {
    [$empresa, $encorpus] = empresaComEncorpus();
    sistemasDeMentira();
    $admin = administrador();

    // O Encorpus pede o primeiro administrador.
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/ativar", ['identificador' => 'alfa'])
        ->assertSessionHasErrors('administrador.nome');
    Http::assertNothingSent();

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/ativar", [
        'identificador' => 'alfa', 'demonstracao' => true, 'administrador' => ['nome' => 'Pessoa Adm', 'email' => 'adm@alfa.test'],
    ])->assertSessionHasNoErrors();

    $encorpus->refresh();
    $ativacao = Ativacao::query()->where('contratacao_id', $encorpus->id)->latest('id')->firstOrFail();

    expect($encorpus->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada)
        ->and($encorpus->demonstracao)->toBeTrue()
        ->and($ativacao->situacao)->toBe('feita')
        ->and(collect($ativacao->passos)->pluck('situacao', 'chave')->all())->toBe(['empresa' => 'feito', 'espera' => 'feito', 'teste' => 'feito'])
        ->and(Registro::query()->where('acao', 'ativacao.passo_feito')->count())->toBe(3)
        ->and(Registro::query()->where('acao', 'ativacao.feita')->exists())->toBeTrue();

    Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
        && $r->url() === 'http://encorpus.test/ecossistema/v1/empresas/alfa'
        && $r['codigo'] === $empresa->codigo && $r['nome'] === 'Clínica Alfa' && $r['situacao'] === 'ativa'
        && $r['demonstracao'] === true && $r['administrador'] === ['nome' => 'Pessoa Adm', 'email' => 'adm@alfa.test']
        && assinaturaConfere($r, 'segredo-do-encorpus-0123456789'));
    Http::assertSent(fn (Request $r) => $r->method() === 'GET' && assinaturaConfere($r, 'segredo-do-encorpus-0123456789'));
    Http::assertNotSent(fn (Request $r) => ! assinaturaConfere($r, 'segredo-do-encorpus-0123456789'));

    // Depois da ativação, a tela mostra os passos e o identificador para ler.
    $this->actingAs($admin)->get("/empresas/{$empresa->id}")->assertInertia(fn ($p) => $p
        ->where('sistemas.0.situacao', 'ativada')->where('sistemas.0.antesDaAtivacao', false)
        ->where('sistemas.0.ativacao.passos.1.chave', 'espera'));
});

it('activates Conectus inside Encorpus: links, keeps the credentials encrypted, saves the connection, tests and syncs', function () {
    [$empresa, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    sistemasDeMentira();
    $admin = administrador();

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$conectus->id}/ativar", ['identificador' => 'alfa-cnx'])
        ->assertSessionHasNoErrors();

    $conectus->refresh();
    expect($conectus->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada)
        ->and($conectus->credenciais)->toBe(['token' => 'cnx_token_secreto_123', 'segredo_dos_avisos' => 'whsec_segredo_secreto_456'])
        ->and(collect(Ativacao::query()->where('contratacao_id', $conectus->id)->firstOrFail()->passos)->pluck('situacao')->unique()->all())->toBe(['feito']);

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/empresas/alfa-cnx/ligacoes/encorpus')
        && $r['identificador_externo'] === 'alfa' && $r['gerar_credenciais'] === true && $r['unidade_padrao'] === 'principal'
        && $r['enderecos'] === ['avisos' => 'https://alfa.exemplo.test/conectus/avisos', 'dominios' => ['https://alfa.exemplo.test']]
        && assinaturaConfere($r, 'segredo-do-conectus-0123456789'));
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'http://encorpus.test/ecossistema/v1/empresas/alfa/conectus'
        && $r['url'] === 'http://conectus.test' && $r['token'] === 'cnx_token_secreto_123' && $r['empresa'] === 'alfa' && $r['unidade'] === 'principal');
    // A conexão do Encorpus aponta para o identificador da ligação no Conectus ("alfa"), não para o da
    // empresa lá ("alfa-cnx"): é por ele que o Conectus reconhece o Encorpus.
    expect($conectus->identificador_da_ligacao)->toBe('alfa');

    // As credenciais nunca vão à tela, aos registros nem ficam abertas no banco.
    $tela = $this->actingAs($admin)->get("/empresas/{$empresa->id}")->getContent();
    expect($tela)->not->toContain('cnx_token_secreto_123')->not->toContain('whsec_segredo_secreto_456')
        ->and(Registro::query()->get()->toJson())->not->toContain('cnx_token_secreto_123')->not->toContain('whsec_segredo')
        ->and((string) DB::table('contratacoes')->where('id', $conectus->id)->value('credenciais'))->not->toContain('cnx_token');
});

it('undoes in reverse order what the activation did when a step fails in the middle, then tries again', function () {
    [$empresa, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    sistemasDeMentira(['POST /ecossistema/v1/empresas/alfa/conectus/testar']);
    $admin = administrador();

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$conectus->id}/ativar", ['identificador' => 'alfa-cnx']);

    $conectus->refresh();
    $passos = collect(Ativacao::query()->where('contratacao_id', $conectus->id)->latest('id')->firstOrFail()->passos)->keyBy('chave');
    expect($conectus->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Falhou)
        ->and($conectus->credenciais)->toBeNull()
        ->and($passos->map->situacao->all())->toBe(['empresa' => 'desfeito', 'ligacao' => 'desfeito', 'conexao' => 'desfeito', 'teste' => 'falhou', 'sincronizar' => 'pendente'])
        ->and($passos['teste']['mensagem'])->toBe('Encorpus: O sistema caiu.');

    $deletes = collect(Http::recorded())->map(fn ($par) => $par[0])->filter(fn (Request $r) => $r->method() === 'DELETE')->map(fn (Request $r) => $r->url())->values()->all();
    expect($deletes)->toBe([
        'http://encorpus.test/ecossistema/v1/empresas/alfa/conectus',
        'http://conectus.test/api/ecossistema/v1/empresas/alfa-cnx/ligacoes/encorpus',
        'http://conectus.test/api/ecossistema/v1/empresas/alfa-cnx',
    ]);

    // Tentar de novo: recomeça do primeiro passo.
    falharCaminhos([]);
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$conectus->id}/tentar-de-novo")->assertSessionHasNoErrors();

    expect($conectus->fresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada)
        ->and(Ativacao::query()->where('contratacao_id', $conectus->id)->count())->toBe(2)
        ->and(Registro::query()->where('acao', 'ativacao.passo_desfeito')->count())->toBe(3)
        ->and(Registro::query()->where('acao', 'ativacao.tentar_de_novo')->exists())->toBeTrue();
});

it('refuses to activate without the API, before the host is activated, or twice', function () {
    [$empresa, $encorpus, $conectus] = empresaComEncorpus(comConectus: true);
    Http::fake();
    $admin = administrador();

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$conectus->id}/ativar", ['identificador' => 'alfa-cnx'])->assertSessionHasErrors('ativar');

    sistemaDaCarga('encorpus')->update(['segredo_da_api' => null]);
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/ativar", ['identificador' => 'alfa', 'administrador' => ['nome' => 'A', 'email' => 'a@a.test']])
        ->assertSessionHasErrors('ativar');

    $encorpus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Ativada]);
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/ativar", ['identificador' => 'alfa'])->assertSessionHasErrors('ativar');
    Http::assertNothingSent();
});

it('switches on a service inside an activated system by sending the new services map', function () {
    [$empresa, $encorpus] = empresaComEncorpus(encorpusAtivado: true);
    sistemasDeMentira();

    $this->actingAs(administrador())->put("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/dentro/".sistemaDaCarga('suporte')->id, ['ligado' => true])
        ->assertSessionHasNoErrors();

    $suporte = Contratacao::query()->where('dentro_de_id', $encorpus->id)->firstOrFail();
    expect($suporte->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada);
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/alfa') && $r['servicos'] === ['suporte' => true]);

    // Desligar o serviço manda o mapa sem ele.
    $this->actingAs(administrador())->put("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/dentro/".sistemaDaCarga('suporte')->id, ['ligado' => false]);
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/alfa') && $r['servicos'] === ['suporte' => false]);
});

it('sends the suspension and the reactivation to every activated system and shows the result per system', function () {
    [$empresa, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    $conectus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Ativada]);
    sistemasDeMentira();
    $admin = administrador();

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/suspender", ['motivo' => 'Falta de pagamento'])
        ->assertSessionHas('resultados', fn ($r) => count($r) === 2 && collect($r)->every(fn ($x) => $x['ok']));

    Http::assertSent(fn (Request $r) => $r->url() === 'http://encorpus.test/ecossistema/v1/empresas/alfa' && $r['situacao'] === 'suspensa' && $r['motivo_da_suspensao'] === 'Falta de pagamento');
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'http://conectus.test/api/ecossistema/v1/empresas/alfa-cnx' && $r['situacao'] === 'suspensa');

    // Um sistema fora do ar: a empresa reativa aqui e a tela diz qual sistema não recebeu.
    falharCaminhos(['PUT /api/ecossistema/v1/empresas/alfa-cnx']);
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/reativar")
        ->assertSessionHas('toast.type', 'warning')
        ->assertSessionHas('resultados', fn ($r) => collect($r)->where('ok', false)->count() === 1);
    expect($conectus->fresh()->erro_no_envio)->toContain('O sistema caiu.');
    Http::assertSent(fn (Request $r) => $r->url() === 'http://encorpus.test/ecossistema/v1/empresas/alfa' && $r['situacao'] === 'ativa');
});

it('switching off an activated subsystem deactivates the link on both sides without deleting anything', function () {
    [$empresa, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    $conectus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Ativada]);
    sistemasDeMentira();

    $this->actingAs(administrador())->put("/empresas/{$empresa->id}/sistemas/{$conectus->id}/ligado", ['ligado' => false])->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/empresas/alfa-cnx/ligacoes/encorpus') && $r['ativa'] === false && $r['gerar_credenciais'] === false);
    Http::assertSent(fn (Request $r) => $r->url() === 'http://encorpus.test/ecossistema/v1/empresas/alfa/conectus' && $r['ativa'] === false);
    Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');
});

it('sends a module change of an activated contract to the system', function () {
    [$empresa, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    $conectus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Ativada]);
    sistemasDeMentira();

    $this->actingAs(administrador())->put("/empresas/{$empresa->id}/sistemas/{$conectus->id}/modulos/cupons", ['ligado' => false])
        ->assertSessionHas('toast.type', 'success');

    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'http://conectus.test/api/ecossistema/v1/empresas/alfa-cnx'
        && $r['modulos']['cupons'] === false && $r['modulos']['catalogo'] === true);
    expect(Registro::query()->where('acao', 'integracao.enviado')->exists())->toBeTrue();
});

it('lets an activation that stopped in the middle be tried again only after 15 minutes', function () {
    [$empresa, $encorpus] = empresaComEncorpus(encorpusAtivado: true);
    sistemasDeMentira();
    $suporte = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('suporte')->id, 'dentro_de_id' => $encorpus->id, 'ligado' => true, 'situacao_da_ativacao' => SituacaoDaAtivacao::EmAndamento]);
    $parada = Ativacao::query()->create(['contratacao_id' => $suporte->id, 'situacao' => 'em_andamento', 'passos' => []]);
    $admin = administrador();

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$suporte->id}/tentar-de-novo")->assertSessionHasErrors('ativar');

    $this->travel(16)->minutes();
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$suporte->id}/tentar-de-novo")->assertSessionHasNoErrors();

    expect($parada->fresh()->situacao)->toBe('falhou')
        ->and($suporte->fresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada);
});

it('sends the services map when a service linked the old way changes inside an activated system', function () {
    [$empresa, $encorpus] = empresaComEncorpus(encorpusAtivado: true);
    sistemasDeMentira();
    $enfeites = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('enfeites')->id, 'dentro_de_id' => $encorpus->id, 'ligado' => false, 'situacao_da_ativacao' => SituacaoDaAtivacao::Antiga]);

    $this->actingAs(administrador())->put("/empresas/{$empresa->id}/sistemas/{$enfeites->id}/ligado", ['ligado' => true])->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/alfa') && $r['servicos'] === ['enfeites' => true]);
    expect($enfeites->fresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada);
});

it('never prepares an activation inside a system that is not activated, whatever the path', function () {
    sistemasDeMentira();
    [, $encorpus] = empresaComEncorpus();
    $suporte = Contratacao::query()->create([
        'empresa_id' => $encorpus->empresa_id, 'sistema_id' => sistemaDaCarga('suporte')->id, 'dentro_de_id' => $encorpus->id, 'ligado' => true,
    ]);

    expect(fn () => Ativador::preparar($suporte->load('dentroDe.sistema'), [], null))
        ->toThrow(FalhaNoSistema::class, 'Ative Encorpus primeiro.');

    expect(Ativacao::query()->count())->toBe(0);
    Http::assertNothingSent();
});

it('sends the services map also to the activated subsystem inside the same system, which serves it', function () {
    [$empresa, $encorpus, $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    $conectus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Ativada]);
    sistemasDeMentira();

    $this->actingAs(administrador())->put("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/dentro/".sistemaDaCarga('enfeites')->id, ['ligado' => true])
        ->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/alfa') && $r['servicos'] === ['enfeites' => true]);
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/alfa-cnx') && $r['servicos'] === ['enfeites' => true]);
});

it('asks the system before failing when the creation request gets no answer, and goes on if it is being prepared', function () {
    [$empresa, $encorpus] = empresaComEncorpus();
    $consultas = 0;
    Http::fake(function (Request $r) use (&$consultas) {
        return match ($r->method()) {
            'PUT' => Http::failedConnection(),
            'GET' => Http::response(empresaDaApi('alfa', 'Clínica Alfa', ['situacao' => ++$consultas === 1 ? 'em_criacao' : 'ativa'])),
            default => Http::response([], 200),
        };
    });

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/ativar", [
        'identificador' => 'alfa', 'administrador' => ['nome' => 'Pessoa Adm', 'email' => 'adm@alfa.test'],
    ])->assertSessionHasNoErrors();

    expect($encorpus->refresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada)
        ->and(Ativacao::query()->latest('id')->first()->passos[0]['mensagem'])->toBe('Encorpus começou a preparar a empresa.');
});

it('fails the creation step when the request gets no answer and the system does not have the company', function () {
    [$empresa, $encorpus] = empresaComEncorpus();
    Http::fake(fn (Request $r) => $r->method() === 'PUT' ? Http::failedConnection() : Http::response(['mensagem' => 'Não há.'], 404));

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/ativar", [
        'identificador' => 'alfa', 'administrador' => ['nome' => 'Pessoa Adm', 'email' => 'adm@alfa.test'],
    ])->assertSessionHasNoErrors();

    expect($encorpus->refresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Falhou)
        ->and(Ativacao::query()->latest('id')->first()->passos[0]['mensagem'])->toContain('não respondeu');
});

it('adopts a company already in use in the system without changing anything there, and reads its name, modules and services', function () {
    [$empresa, $encorpus] = empresaComEncorpus();
    $encorpus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Antiga]);
    $naProducao = empresaDaApi('alfa', 'Clínica Alfa da Produção', [
        'adotada' => true, 'gerida_pelo_ecossistema' => true, 'codigo_no_ecossistema' => $empresa->codigo,
        'modulos' => ['contratos' => true, 'financeiro' => false], 'demonstracao' => false,
        'servicos' => ['suporte' => true, 'enfeites' => false],
    ]);
    Http::fake(fn (Request $r) => match ($r->method()) {
        'PUT' => Http::response($naProducao),
        'GET' => Http::response([...$naProducao, 'adotada' => null]),
        default => Http::response(['mensagem' => 'Nada deveria ser apagado.'], 500),
    });
    sistemaDaCarga('encorpus')->modulos()->firstOrCreate(['chave' => 'financeiro'], ['nome' => 'Financeiro']);
    $admin = administrador();

    // A ligada do jeito antigo não pede o primeiro administrador (ela já tem).
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/ativar", ['identificador' => 'alfa'])->assertSessionHasNoErrors();

    $encorpus->refresh();
    $servicos = Contratacao::query()->where('dentro_de_id', $encorpus->id)->with('sistema')->get()->mapWithKeys(fn (Contratacao $c) => [$c->sistema->codigo => [$c->ligado, $c->situacao_da_ativacao->value]])->all();
    $passo = Ativacao::query()->where('contratacao_id', $encorpus->id)->latest('id')->firstOrFail()->passos[0]['mensagem'];

    expect($encorpus->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada)
        ->and($encorpus->nome_no_sistema)->toBe('Clínica Alfa da Produção')
        ->and($encorpus->modulos)->toBe(['financeiro' => false])
        ->and($servicos)->toEqualCanonicalizing(['suporte' => [true, 'ativada'], 'enfeites' => [false, 'nao_ativada']])
        ->and($passo)->toContain('adotada em Encorpus: nada dela mudou lá')
        ->and($passo)->toContain('o nome, os módulos, a demonstração e os serviços');

    // Só o PUT (sem o administrador) e a conferência; nada desfeito nem apagado.
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && ! isset($r['administrador']));
    Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');

    // Daí em diante, o que vai ao sistema é o que foi lido de lá (o nome e os módulos não mudam sem querer).
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/modulos/financeiro", ['ligado' => true])->assertSessionHasNoErrors();
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r['nome'] === 'Clínica Alfa da Produção'
        && $r['modulos']['financeiro'] === true && $r['servicos'] === ['enfeites' => false, 'suporte' => true]);
});

it('keeps a company suspended in the system suspended on adoption, there and in the Ecosystem', function () {
    [$empresa, $encorpus] = empresaComEncorpus();
    $encorpus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Antiga]);
    $naProducao = empresaDaApi('alfa', 'Clínica Alfa', ['adotada' => true, 'gerida_pelo_ecossistema' => true, 'situacao' => 'suspensa', 'motivo_da_suspensao' => 'Contrato em revisão']);
    Http::fake(fn (Request $r) => match ($r->method()) {
        'PUT' => Http::response($naProducao),
        'GET' => Http::response([...$naProducao, 'adotada' => null]),
        default => Http::response(['mensagem' => 'Nada deveria ser apagado.'], 500),
    });
    $admin = administrador();

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/ativar", ['identificador' => 'alfa'])->assertSessionHasNoErrors();

    $empresa->refresh();
    $passo = Ativacao::query()->where('contratacao_id', $encorpus->id)->latest('id')->firstOrFail()->passos[0]['mensagem'];
    expect($encorpus->fresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada)
        ->and($empresa->situacao)->toBe(SituacaoDaEmpresa::Suspensa)
        ->and($empresa->motivo_da_suspensao)->toBe('Contrato em revisão')
        ->and($passo)->toContain('continua suspensa, lá e no Ecossistema')
        ->and(Registro::query()->where('acao', 'empresa.suspensa')->where('alvo_id', $empresa->id)->sole()->descricao)->toContain('lido na adoção');

    // O próximo envio manda a empresa suspensa: nada a reativa lá.
    Http::fake(['*' => Http::response($naProducao)]);
    Provisionamento::enviar($encorpus->fresh(), 'teste');
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r['situacao'] === 'suspensa' && $r['motivo_da_suspensao'] === 'Contrato em revisão');
    Http::assertNotSent(fn (Request $r) => $r->method() === 'PUT' && $r['situacao'] === 'ativa');
});

it('warns on adoption when the subsystem is suspended but the company is active, without suspending the host', function () {
    [$empresa, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    $conectus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Antiga]);
    sistemasDeMentira();
    $GLOBALS['conexaoNoEncorpus'] = ['conectus' => ['ligado' => true, 'empresa' => 'alfa-antiga', 'ativa' => true]];
    $GLOBALS['ligacoesNoConectus'] = [['sistema' => 'encorpus', 'identificador_externo' => 'alfa-antiga']];
    $GLOBALS['empresaNoConectus'] = ['adotada' => true, 'situacao' => 'suspensa'];

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$conectus->id}/ativar", ['identificador' => 'alfa-cnx'])->assertSessionHasNoErrors();

    $passo = collect(Ativacao::query()->where('contratacao_id', $conectus->id)->latest('id')->firstOrFail()->passos)->keyBy('chave')['empresa']['mensagem'];
    expect($empresa->fresh()->situacao)->toBe(SituacaoDaEmpresa::Ativa)
        ->and($passo)->toContain('suspensa em Conectus, mas ativa no Ecossistema');
});

it('adopts a link kept under another connected system, as the demonstration clinic has it, without touching the old one', function () {
    [$empresa, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    $conectus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Antiga]);
    sistemasDeMentira();
    // Como a clínica de demonstração: a conexão do Encorpus usa a ligação "demonstracao", do sistema
    // ligado "encorpus-demonstracao"; a do sistema "encorpus" é outra, antiga ("alfa-velha").
    $GLOBALS['conexaoNoEncorpus'] = ['conectus' => ['ligado' => true, 'empresa' => 'demonstracao', 'ativa' => true]];
    $GLOBALS['ligacoesNoConectus'] = [
        ['sistema' => 'encorpus', 'identificador_externo' => 'alfa-velha', 'ativa' => false],
        ['sistema' => 'encorpus-demonstracao', 'identificador_externo' => 'demonstracao', 'ativa' => true],
    ];

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$conectus->id}/ativar", ['identificador' => 'alfa-cnx'])->assertSessionHasNoErrors();

    $conectus->refresh();
    expect($conectus->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada)
        ->and($conectus->identificador_da_ligacao)->toBe('demonstracao')
        ->and($conectus->sistema_da_ligacao)->toBe('encorpus-demonstracao')
        ->and($conectus->credenciais)->toBeNull();
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/alfa-cnx/ligacoes/encorpus-demonstracao') && $r['identificador_externo'] === 'demonstracao');
    Http::assertNotSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/ligacoes/encorpus'));
    Http::assertNotSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/alfa/conectus'));

    // Os envios seguintes também vão à ligação que funciona.
    Provisionamento::enviar($conectus->fresh(), 'teste');
    Http::assertNotSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/ligacoes/encorpus'));
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'http://encorpus.test/ecossistema/v1/empresas/alfa/conectus' && $r['empresa'] === 'demonstracao');
});

it('adopts Conectus inside Encorpus keeping the link and the credentials that already work', function () {
    [$empresa, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    $conectus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Antiga]);
    sistemasDeMentira();
    // O Encorpus já tem a conexão com a empresa alfa-cnx do Conectus, pela ligação antiga "alfa-antiga"
    // (como a clínica de demonstração: o identificador da ligação não é o da empresa no Conectus).
    $GLOBALS['conexaoNoEncorpus'] = ['conectus' => ['ligado' => true, 'empresa' => 'alfa-antiga', 'ativa' => true]];
    $GLOBALS['ligacoesNoConectus'] = [['sistema' => 'encorpus', 'identificador_externo' => 'alfa-antiga']];

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$conectus->id}/ativar", ['identificador' => 'alfa-cnx'])->assertSessionHasNoErrors();

    $conectus->refresh();
    $passos = collect(Ativacao::query()->where('contratacao_id', $conectus->id)->latest('id')->firstOrFail()->passos)->keyBy('chave');
    expect($conectus->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada)
        ->and($conectus->credenciais)->toBeNull()
        ->and($passos['ligacao']['mensagem'])->toContain('nada foi gerado')
        ->and($passos['conexao']['mensagem'])->toContain('ficou como está');

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/empresas/alfa-cnx/ligacoes/encorpus') && $r['gerar_credenciais'] === false && $r['identificador_externo'] === 'alfa-antiga');
    Http::assertNotSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/alfa/conectus'));
    expect($conectus->identificador_da_ligacao)->toBe('alfa-antiga');

    // Sincronizar depois mantém a ligação e a conexão no identificador antigo.
    Provisionamento::enviar($conectus->fresh(), 'teste');
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'http://encorpus.test/ecossistema/v1/empresas/alfa/conectus' && $r['empresa'] === 'alfa-antiga');
    Http::assertNotSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/ligacoes/encorpus') && $r['identificador_externo'] !== 'alfa-antiga');
    Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/conectus/sincronizar'));
    Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');
});

it('never undoes the connection that already worked when a later adoption step fails', function () {
    [$empresa, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    sistemasDeMentira(['POST /ecossistema/v1/empresas/alfa/conectus/testar']);
    $GLOBALS['conexaoNoEncorpus'] = ['conectus' => ['ligado' => true, 'empresa' => 'alfa-antiga', 'ativa' => true]];
    $GLOBALS['ligacoesNoConectus'] = [['sistema' => 'encorpus', 'identificador_externo' => 'alfa-antiga']];

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$conectus->id}/ativar", ['identificador' => 'alfa-cnx']);

    $deletes = collect(Http::recorded())->map(fn ($par) => $par[0])->filter(fn (Request $r) => $r->method() === 'DELETE')->map(fn (Request $r) => $r->url())->values()->all();
    expect($conectus->fresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Falhou)
        // Só a marca do Ecossistema sai da empresa adotada; a ligação e a conexão ficam.
        ->and($deletes)->toBe(['http://conectus.test/api/ecossistema/v1/empresas/alfa-cnx']);
});

it('refuses to adopt a connection that points to another company, before changing anything', function () {
    [$empresa, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    sistemasDeMentira();
    $GLOBALS['conexaoNoEncorpus'] = ['conectus' => ['ligado' => true, 'empresa' => 'outra-loja', 'ativa' => true]];
    $GLOBALS['ligacoesNoConectus'] = [['sistema' => 'encorpus', 'identificador_externo' => 'alfa-antiga']];

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$conectus->id}/ativar", ['identificador' => 'alfa-cnx']);

    $passo = Ativacao::query()->where('contratacao_id', $conectus->id)->latest('id')->firstOrFail()->passos[0];
    expect($passo['situacao'])->toBe('falhou')
        ->and($passo['mensagem'])->toContain('"outra-loja"');
    Http::assertNotSent(fn (Request $r) => $r->method() !== 'GET');
});

it('refuses to adopt when the Conectus company has no link with Encorpus, before changing anything', function () {
    [$empresa, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    sistemasDeMentira();
    $GLOBALS['conexaoNoEncorpus'] = ['conectus' => ['ligado' => true, 'empresa' => 'alfa-antiga', 'ativa' => true]];

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$conectus->id}/ativar", ['identificador' => 'alfa-cnx']);

    $passo = Ativacao::query()->where('contratacao_id', $conectus->id)->latest('id')->firstOrFail()->passos[0];
    expect($passo['situacao'])->toBe('falhou')
        ->and($passo['mensagem'])->toContain('"alfa-antiga"')->toContain('não tem ligação')
        ->and($conectus->fresh()->identificador_da_ligacao)->toBeNull();
    Http::assertNotSent(fn (Request $r) => $r->method() !== 'GET');
});

it('a subsystem activated before the link identifier was kept reads it from the subsystem when syncing', function () {
    [, , $conectus] = empresaComEncorpus(encorpusAtivado: true, comConectus: true);
    $conectus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Ativada]);
    sistemasDeMentira();
    $GLOBALS['ligacoesNoConectus'] = [['sistema' => 'encorpus', 'identificador_externo' => 'alfa-antiga']];

    Provisionamento::enviar($conectus->fresh(), 'teste');

    expect($conectus->fresh()->identificador_da_ligacao)->toBe('alfa-antiga');
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/alfa-cnx/ligacoes/encorpus') && $r['identificador_externo'] === 'alfa-antiga');
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'http://encorpus.test/ecossistema/v1/empresas/alfa/conectus' && $r['empresa'] === 'alfa-antiga');
});
