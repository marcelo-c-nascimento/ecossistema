<?php

use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\ModuloDoSistema;
use App\Models\Registro;
use App\Models\Sistema;
use App\Support\Integracao\ClienteDoSistema;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

it('registers a system with any combination of the three boxes and where it can be linked', function () {
    $admin = administrador();

    $this->actingAs($admin)->post('/sistemas', [
        'nome' => 'Agenda Online', 'codigo' => 'agenda-online', 'descricao' => 'Teste',
        'e_sistema' => true, 'e_subsistema' => true, 'e_servico' => true,
        'liga_em' => [sistemaDaCarga('encorpus')->id],
    ])->assertRedirect();

    $novo = sistemaDaCarga('agenda-online');
    expect($novo->papeis())->toBe(['Sistema', 'Subsistema', 'Serviço'])
        ->and($novo->ligaEm()->pluck('codigo')->all())->toBe(['encorpus'])
        ->and(Registro::query()->where('acao', 'sistema.criado')->where('alvo_id', $novo->id)->exists())->toBeTrue();

    // Marcado como Serviço: ganha uma entrada no grupo "Serviços" do menu.
    $this->actingAs($admin)->get('/')->assertInertia(fn ($p) => $p->where('servicos', fn ($s) => collect($s)->pluck('codigo')->contains('agenda-online')));
    $this->actingAs($admin)->get('/servicos/agenda-online')->assertOk()->assertInertia(fn ($p) => $p->component('servicos/Show')->where('servico.nome', 'Agenda Online'));
});

it('does not ask where a service can be linked, only a subsystem', function () {
    $admin = administrador();

    $this->actingAs($admin)->post('/sistemas', ['nome' => 'Nada', 'codigo' => 'nada', 'e_sistema' => false, 'e_subsistema' => false, 'e_servico' => false])
        ->assertSessionHasErrors('e_sistema');
    $this->actingAs($admin)->post('/sistemas', ['nome' => 'Sub', 'codigo' => 'sub', 'e_sistema' => false, 'e_subsistema' => true, 'e_servico' => false, 'liga_em' => []])
        ->assertSessionHasErrors('liga_em');
    $this->actingAs($admin)->post('/sistemas', ['nome' => 'Dentro', 'codigo' => 'dentro', 'e_sistema' => false, 'e_subsistema' => true, 'e_servico' => false, 'liga_em' => [sistemaDaCarga('suporte')->id]])
        ->assertSessionHasErrors('liga_em.0');
    $this->actingAs($admin)->post('/sistemas', ['nome' => 'Código', 'codigo' => 'Com Espaço', 'e_sistema' => true, 'e_subsistema' => false, 'e_servico' => false])
        ->assertSessionHasErrors('codigo');

    // Serviço sem "onde pode ligar": vale em todo Sistema.
    $this->actingAs($admin)->post('/sistemas', ['nome' => 'Pesquisa', 'codigo' => 'pesquisa', 'e_sistema' => false, 'e_subsistema' => false, 'e_servico' => true, 'liga_em' => [sistemaDaCarga('encorpus')->id]])
        ->assertSessionHasNoErrors();
    $pesquisa = sistemaDaCarga('pesquisa');
    expect($pesquisa->ligaEm()->count())->toBe(0)
        ->and($pesquisa->podeLigarDentroDe(sistemaDaCarga('encorpus')))->toBeTrue()
        ->and($pesquisa->podeLigarDentroDe(sistemaDaCarga('conectus')))->toBeTrue()
        ->and(sistemaDaCarga('conectus')->podemLigarAqui()->pluck('codigo')->all())->toContain('pesquisa', 'suporte', 'enfeites');
});

it('only shows the service pages for items marked as service', function () {
    // O Suporte e os Enfeites têm a tela de operação própria (Serviços › Suporte, › Enfeites);
    // um serviço novo cai na página genérica.
    $suporte = $this->actingAs(administrador())->get('/servicos/suporte')->assertOk();
    expect($suporte->viewData('page')['component'])->not->toBe('servicos/Show');
    $novo = Sistema::query()->forceCreate(['codigo' => 'avisos', 'nome' => 'Avisos', 'descricao' => 'Teste.', 'e_sistema' => false, 'e_subsistema' => false, 'e_servico' => true]);
    $this->actingAs(administrador())->get('/servicos/avisos')->assertOk()
        ->assertInertia(fn ($p) => $p->component('servicos/Show')->where('servico.nome', $novo->nome)->where('servico.ligaEm', ['qualquer sistema']));
    $this->actingAs(administrador())->get('/servicos/encorpus')->assertNotFound();
});

it('keeps the code, edits the rest and lists the companies that have it', function () {
    $admin = administrador();
    $encorpus = sistemaDaCarga('encorpus');
    $empresa = Empresa::factory()->create(['nome' => 'Empresa Alfa']);
    Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => $encorpus->id, 'identificador' => 'alfa', 'ligado' => true]);

    $this->actingAs($admin)->put("/sistemas/{$encorpus->id}", [
        'nome' => 'Encorpus', 'codigo' => 'outro', 'descricao' => 'Nova descrição',
        'e_sistema' => true, 'e_subsistema' => false, 'e_servico' => false, 'liga_em' => [],
    ])->assertSessionHasNoErrors();

    expect($encorpus->fresh()->codigo)->toBe('encorpus')->and($encorpus->fresh()->descricao)->toBe('Nova descrição');

    $this->actingAs($admin)->get("/sistemas/{$encorpus->id}")
        ->assertInertia(fn ($p) => $p->component('sistemas/Show')
            ->where('empresas.0.nome', 'Empresa Alfa')->where('empresas.0.como', 'Contratado')
            ->where('empresas.0.identificador', 'alfa')->where('empresas.0.ativacao', 'nao_ativada')
            // O que pode ser ligado dentro: com os papéis (nunca "Suporte ()").
            ->where('sistema.podemLigarAqui', fn ($itens) => collect($itens)->every(fn ($i) => $i['papeis'] !== []))
            ->missing('sistema.segredo_da_api'));
});

it('does not remove a system, a role or a host that companies are using', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();
    $encorpus = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('encorpus')->id, 'ligado' => true]);
    Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('conectus')->id, 'dentro_de_id' => $encorpus->id, 'ligado' => true]);
    $conectus = sistemaDaCarga('conectus');

    $this->actingAs($admin)->delete("/sistemas/{$conectus->id}")->assertSessionHasErrors('sistema');
    $this->actingAs($admin)->put("/sistemas/{$conectus->id}", [
        'nome' => 'Conectus', 'e_sistema' => true, 'e_subsistema' => false, 'e_servico' => false, 'liga_em' => [],
    ])->assertSessionHasErrors('e_subsistema');

    expect(Sistema::query()->whereKey($conectus->id)->exists())->toBeTrue();
});

it('deletes a system nobody has, with its modules', function () {
    $admin = administrador();
    $enfeites = sistemaDaCarga('enfeites');
    $enfeites->modulos()->create(['chave' => 'confete', 'nome' => 'Confete']);

    $this->actingAs($admin)->delete("/sistemas/{$enfeites->id}")->assertRedirect('/sistemas');

    expect(Sistema::query()->whereKey($enfeites->id)->exists())->toBeFalse()
        ->and(ModuloDoSistema::query()->where('chave', 'confete')->exists())->toBeFalse();
});

it('keeps the API secret encrypted, never on the screen, and blank keeps it', function () {
    $admin = administrador();
    $encorpus = sistemaDaCarga('encorpus');

    $this->actingAs($admin)->put("/sistemas/{$encorpus->id}/conexao", ['endereco_da_api' => 'nao é url', 'segredo_da_api' => 'curto', 'pede_administrador' => true])
        ->assertSessionHasErrors(['endereco_da_api', 'segredo_da_api']);
    $this->actingAs($admin)->put("/sistemas/{$encorpus->id}/conexao", ['endereco_da_api' => 'http://encorpus.test/ecossistema/v1', 'segredo_da_api' => 'segredo-muito-secreto-123', 'pede_administrador' => true])
        ->assertSessionHasNoErrors();
    $this->actingAs($admin)->put("/sistemas/{$encorpus->id}/conexao", ['endereco_da_api' => 'http://encorpus.test/ecossistema/v1', 'segredo_da_api' => '', 'pede_administrador' => true])
        ->assertSessionHasNoErrors();

    expect($encorpus->fresh()->segredo_da_api)->toBe('segredo-muito-secreto-123')
        ->and(DB::table('sistemas')->where('id', $encorpus->id)->value('segredo_da_api'))->not->toContain('segredo-muito-secreto')
        ->and(Registro::query()->get()->toJson())->not->toContain('segredo-muito-secreto');

    $resposta = $this->actingAs($admin)->get("/sistemas/{$encorpus->id}");
    expect($resposta->getContent())->not->toContain('segredo-muito-secreto');
    $resposta->assertInertia(fn ($p) => $p->where('sistema.temSegredo', true));
});

it('tests the connection with GET estado, signed with the HMAC of the contract', function () {
    configurarApis();
    $encorpus = sistemaDaCarga('encorpus');
    Http::fake(['encorpus.test/*' => Http::response(['sistema' => 'encorpus', 'versao' => 'v0.9', 'modulos' => [], 'servicos' => ['suporte'], 'subsistemas' => ['conectus']])]);

    $this->actingAs(administrador())->post("/sistemas/{$encorpus->id}/conexao/testar")->assertSessionHas('toast.type', 'success');

    Http::assertSent(function (Request $r) {
        $timestamp = (int) $r->header('X-Ecossistema-Timestamp')[0];

        return $r->method() === 'GET'
            && $r->url() === 'http://encorpus.test/ecossistema/v1/estado'
            && abs($timestamp - time()) < 5
            && $r->header('X-Ecossistema-Assinatura')[0] === 'sha256='.hash_hmac('sha256', $timestamp.'.', 'segredo-do-encorpus-0123456789');
    });
    expect($encorpus->fresh()->estado['versao'])->toBe('v0.9');
});

it('shows a clear message when the connection fails', function () {
    configurarApis();
    Http::fake(['encorpus.test/*' => Http::response(['mensagem' => 'Assinatura inválida.'], 401)]);

    $this->actingAs(administrador())->post('/sistemas/'.sistemaDaCarga('encorpus')->id.'/conexao/testar')
        ->assertSessionHas('toast.message', 'Encorpus: Assinatura inválida.');
});

it('updates the modules from the system without deleting the ones it no longer reports', function () {
    configurarApis();
    $conectus = sistemaDaCarga('conectus');
    $empresa = Empresa::factory()->create();
    Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => $conectus->id, 'identificador' => 'loja', 'ligado' => true, 'modulos' => ['cupons' => false]]);

    Http::fake(['conectus.test/*' => Http::response(['sistema' => 'conectus', 'modulos' => [
        ['chave' => 'catalogo', 'nome' => 'Catálogo', 'descricao' => 'Novo texto'],
        ['chave' => 'agenda', 'nome' => 'Agenda', 'descricao' => 'Novo módulo'],
    ]])]);

    $this->actingAs(administrador())->post("/sistemas/{$conectus->id}/modulos/atualizar")->assertSessionHas('toast.type', 'warning');

    $modulos = $conectus->modulos()->get()->keyBy('chave');
    expect($modulos->keys()->all())->toContain('agenda', 'cupons', 'catalogo')
        ->and($modulos['catalogo']->nome)->toBe('Catálogo')
        ->and($modulos['catalogo']->fora_do_sistema)->toBeFalse()
        ->and($modulos['cupons']->fora_do_sistema)->toBeTrue()
        ->and($modulos['agenda']->fora_do_sistema)->toBeFalse();
});

it('adds, edits and removes a module by hand', function () {
    $admin = administrador();
    $conectus = sistemaDaCarga('conectus');
    $empresa = Empresa::factory()->create();
    $c = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => $conectus->id, 'identificador' => 'loja', 'ligado' => true, 'modulos' => ['cupons' => false]]);

    $this->actingAs($admin)->post("/sistemas/{$conectus->id}/modulos", ['chave' => 'Com Espaço', 'nome' => 'X'])->assertSessionHasErrors('chave');
    $this->actingAs($admin)->post("/sistemas/{$conectus->id}/modulos", ['chave' => 'agenda', 'nome' => 'Agenda'])->assertSessionHasNoErrors();
    $agenda = $conectus->modulos()->where('chave', 'agenda')->firstOrFail();
    $this->actingAs($admin)->put("/sistemas/{$conectus->id}/modulos/{$agenda->id}", ['nome' => 'Agenda online', 'descricao' => 'Marcação'])->assertSessionHasNoErrors();
    expect($agenda->fresh()->nome)->toBe('Agenda online');

    $cupons = $conectus->modulos()->where('chave', 'cupons')->firstOrFail();
    $this->actingAs($admin)->get("/sistemas/{$conectus->id}")->assertInertia(fn ($p) => $p->where('modulos', fn ($m) => collect($m)->firstWhere('chave', 'cupons')['desligadoEm'] === 1));
    $this->actingAs($admin)->delete("/sistemas/{$conectus->id}/modulos/{$cupons->id}")->assertSessionHasNoErrors();

    expect(ModuloDoSistema::query()->whereKey($cupons->id)->exists())->toBeFalse()
        ->and($c->fresh()->modulos)->toBe([]);
});

it('builds the signature exactly as the contract says', function () {
    expect(ClienteDoSistema::assinatura('s', 1700000000, '{"a":1}'))->toBe('sha256='.hash_hmac('sha256', '1700000000.{"a":1}', 's'));
});

it('sends a name to another address only when configured, keeping the Host header', function () {
    config(['services.ecossistema.redirecionar_nomes' => '']);

    expect(ClienteDoSistema::redirecionar('http://plataforma.localhost/ecossistema/v1/estado'))
        ->toBe(['http://plataforma.localhost/ecossistema/v1/estado', null]);

    config(['services.ecossistema.redirecionar_nomes' => 'outro.test=x.test, plataforma.localhost=host.docker.internal']);

    expect(ClienteDoSistema::redirecionar('http://plataforma.localhost/ecossistema/v1/estado'))
        ->toBe(['http://host.docker.internal/ecossistema/v1/estado', 'plataforma.localhost'])
        ->and(ClienteDoSistema::redirecionar('http://plataforma.localhost:8080/x'))
        ->toBe(['http://host.docker.internal:8080/x', 'plataforma.localhost:8080']);
});
