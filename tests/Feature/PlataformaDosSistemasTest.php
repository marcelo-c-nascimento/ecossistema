<?php

use App\Enums\SituacaoDaAtivacao;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\GrupoDeEmpresas;
use App\Models\Registro;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * O que era da Plataforma do Encorpus, agora no Ecossistema (Etapa 3): por empresa, os domínios,
 * o grupo dos dois lados e a conexão do subsistema; no sistema, o Coolify e as perguntas ao
 * assistente; e os registros do sistema. Sempre pela API assinada, conforme as características
 * que o sistema informa, com cada pedido nos Registros.
 */

const CARACTERISTICAS_DA_PLATAFORMA = ['atende_saude' => true, 'dominios' => true, 'grupo' => true, 'coolify' => true, 'assistente' => true, 'registros' => true];

beforeEach(function () {
    configurarApis();
    sistemaDaCarga('encorpus')->update(['estado' => ['versao' => 'v1', 'caracteristicas' => CARACTERISTICAS_DA_PLATAFORMA]]);

    $this->empresa = Empresa::factory()->create(['nome' => 'Clínica Alfa']);
    $this->encorpus = Contratacao::query()->create([
        'empresa_id' => $this->empresa->id, 'sistema_id' => sistemaDaCarga('encorpus')->id, 'identificador' => 'alfa', 'ligado' => true,
        'situacao_da_ativacao' => SituacaoDaAtivacao::Ativada,
    ]);
    $this->base = "/empresas/{$this->empresa->id}/sistemas/{$this->encorpus->id}";
});

/** A assinatura que o sistema confere. */
function assinadoPeloEcossistema(Request $r): bool
{
    $timestamp = $r->header('X-Ecossistema-Timestamp')[0] ?? '';

    return ($r->header('X-Ecossistema-Assinatura')[0] ?? '') === 'sha256='.hash_hmac('sha256', $timestamp.'.'.$r->body(), 'segredo-do-encorpus-0123456789');
}

function dominiosDoEncorpus(): array
{
    return [
        'dominios' => [
            ['id' => 1, 'dominio' => 'alfa.clinicas.test', 'principal' => true, 'visto_em' => null, 'coolify' => 'aplicado', 'automatico' => true, 'passo_manual' => null],
        ],
        'coolify' => ['configurado' => true, 'deploy_pendente_desde' => null, 'host_da_plataforma' => 'plataforma.test'],
        'dominio_das_clinicas' => 'clinicas.test',
        'clinica' => ['slug' => 'alfa', 'banco' => 'clinica_alfa', 'situacao' => 'ativa', 'rotulo_da_situacao' => 'Ativa'],
    ];
}

it('shows nothing when the system does not report the platform characteristics or the company is not in it', function () {
    Http::fake();
    sistemaDaCarga('encorpus')->update(['estado' => ['caracteristicas' => ['atende_saude' => true]]]);

    $this->actingAs(suporte())->getJson("{$this->base}/plataforma")->assertOk()->assertExactJson(['disponivel' => false]);

    sistemaDaCarga('encorpus')->update(['estado' => ['caracteristicas' => CARACTERISTICAS_DA_PLATAFORMA]]);
    $this->encorpus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::NaoAtivada]);
    $this->actingAs(suporte())->getJson("{$this->base}/plataforma")->assertOk()->assertExactJson(['disponivel' => false]);

    Http::assertNothingSent();
});

it('reads the domains, the summary and the group of both sides, signed, for both roles', function () {
    $grupo = GrupoDeEmpresas::query()->create(['nome' => 'Rede Alfa']);
    $this->empresa->update(['grupo_id' => $grupo->id]);
    Http::fake([
        'encorpus.test/ecossistema/v1/empresas/alfa/dominios' => Http::response(dominiosDoEncorpus()),
        'encorpus.test/ecossistema/v1/empresas/alfa/grupo' => Http::response(['nome' => 'Rede alfa', 'outras' => ['Beta'], 'usuarios' => 3, 'grupos' => ['Rede alfa']]),
    ]);

    $this->actingAs(suporte())->getJson("{$this->base}/plataforma")->assertOk()
        ->assertJsonPath('disponivel', true)
        ->assertJsonPath('identificador', 'alfa')
        ->assertJsonPath('dominios.dominios.0.dominio', 'alfa.clinicas.test')
        ->assertJsonPath('dominios.clinica.banco', 'clinica_alfa')
        ->assertJsonPath('grupo.noSistema.nome', 'Rede alfa')
        ->assertJsonPath('grupo.noEcossistema', 'Rede Alfa')
        ->assertJsonPath('erro', null);

    Http::assertSent(fn (Request $r) => $r->method() === 'GET' && assinadoPeloEcossistema($r));
});

it('shows the system error in the panel instead of failing the company page', function () {
    Http::fake(['*' => Http::response(['mensagem' => 'Fora do ar.'], 503)]);

    $this->actingAs(administrador())->getJson("{$this->base}/plataforma")->assertOk()
        ->assertJsonPath('disponivel', true)
        ->assertJsonPath('erro', 'Encorpus: Fora do ar.');
});

it('adds a domain in the system, shows its answer and records who asked', function () {
    Http::fake(['encorpus.test/ecossistema/v1/empresas/alfa/dominios' => Http::response([
        'dominio' => ['id' => 2, 'dominio' => 'portal.alfa.com.br'], 'coolify' => 'manual',
        'aviso' => 'A API do Coolify não está configurada.', 'mensagem' => 'Domínio portal.alfa.com.br adicionado; falta o passo no Coolify.',
    ], 201)]);

    $this->actingAs(administrador())->from("/empresas/{$this->empresa->id}")
        ->post("{$this->base}/dominios", ['dominio' => 'portal.alfa.com.br', 'principal' => true])
        ->assertRedirect("/empresas/{$this->empresa->id}")
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'Domínio portal.alfa.com.br adicionado; falta o passo no Coolify.']);

    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['dominio'] === 'portal.alfa.com.br' && $r['principal'] === true && assinadoPeloEcossistema($r));
    expect(Registro::query()->where('acao', 'sistema.dominio_adicionado')->sole()->descricao)->toBe('Adicionou o domínio portal.alfa.com.br a Clínica Alfa em Encorpus.');
});

it('shows the refusal of the system on the field', function () {
    Http::fake(['*' => Http::response(['mensagem' => 'Este domínio já está cadastrado.'], 422)]);

    $this->actingAs(administrador())->post("{$this->base}/dominios", ['dominio' => 'alfa.clinicas.test'])
        ->assertSessionHasErrors(['dominio' => 'Encorpus: Este domínio já está cadastrado.']);
    expect(Registro::query()->where('acao', 'sistema.dominio_adicionado')->exists())->toBeFalse();
});

it('removes, makes main and checks the DNS of a domain by its id in the system', function () {
    Http::fake([
        'encorpus.test/ecossistema/v1/empresas/alfa/dominios/7' => Http::response(['removido' => true, 'aviso' => null, 'mensagem' => 'Domínio portal.alfa.com.br removido.']),
        'encorpus.test/ecossistema/v1/empresas/alfa/dominios/7/principal' => Http::response(['dominio' => ['id' => 7, 'dominio' => 'portal.alfa.com.br', 'principal' => true], 'mensagem' => 'portal.alfa.com.br é agora o domínio principal.']),
        'encorpus.test/ecossistema/v1/empresas/alfa/dominios/7/conferir' => Http::response(['situacao' => 'proxy', 'mensagem' => 'Passa pelo proxy da Cloudflare.']),
    ]);
    $admin = administrador();

    $this->actingAs($admin)->post("{$this->base}/dominios/7/principal")->assertSessionHas('toast.type', 'success');
    $this->actingAs($admin)->post("{$this->base}/dominios/7/conferir")->assertSessionHas('toast', ['type' => 'warning', 'message' => 'Passa pelo proxy da Cloudflare.']);
    $this->actingAs($admin)->delete("{$this->base}/dominios/7")->assertSessionHas('toast.message', 'Domínio portal.alfa.com.br removido.');

    Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/empresas/alfa/dominios/7'));
    expect(Registro::query()->where('acao', 'sistema.dominio_principal')->exists())->toBeTrue()
        ->and(Registro::query()->where('acao', 'sistema.dominio_removido')->exists())->toBeTrue();
});

it('only the administrator role changes, and only the systems of the company', function () {
    Http::fake();
    $outra = Empresa::factory()->create();

    $this->actingAs(suporte())->post("{$this->base}/dominios", ['dominio' => 'x.alfa.com.br'])->assertForbidden();
    $this->actingAs(suporte())->post('/sistemas/'.sistemaDaCarga('encorpus')->id.'/coolify/aplicar')->assertForbidden();
    $this->actingAs(administrador())->post("/empresas/{$outra->id}/sistemas/{$this->encorpus->id}/dominios", ['dominio' => 'x.alfa.com.br'])->assertNotFound();
    $this->actingAs(administrador())->getJson("/empresas/{$outra->id}/sistemas/{$this->encorpus->id}/plataforma")->assertNotFound();

    Http::assertNothingSent();
});

it('takes the Ecosystem group to the system, or takes the company out of the group there', function () {
    Http::fake(['*' => Http::response(['grupo' => ['nome' => 'Rede Alfa'], 'mudou' => true, 'mensagem' => 'A clínica está no grupo Rede Alfa.'])]);
    $this->empresa->update(['grupo_id' => GrupoDeEmpresas::query()->create(['nome' => 'Rede Alfa'])->id]);

    $this->actingAs(administrador())->put("{$this->base}/grupo")->assertSessionHas('toast.message', 'A clínica está no grupo Rede Alfa.');
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/alfa/grupo') && $r['grupo'] === 'Rede Alfa');

    $this->empresa->update(['grupo_id' => null]);
    $this->actingAs(administrador())->put("{$this->base}/grupo")->assertRedirect();
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->data() === ['grupo' => null]);
    expect(Registro::query()->where('acao', 'sistema.grupo_levado')->count())->toBe(2);
});

it('brings the system group into the Ecosystem without duplicating a group with the same name', function () {
    $existente = GrupoDeEmpresas::query()->create(['nome' => 'Rede Alfa']);
    Http::fake(['*' => Http::sequence()
        ->push(['nome' => 'rede  alfa', 'outras' => [], 'usuarios' => 1, 'grupos' => []])
        ->push(['nome' => 'Rede Nova', 'outras' => [], 'usuarios' => 1, 'grupos' => []])
        ->push(['nome' => null, 'outras' => [], 'usuarios' => 0, 'grupos' => []])]);
    $admin = administrador();

    $this->actingAs($admin)->post("{$this->base}/grupo/trazer")->assertSessionHas('toast.type', 'success');
    expect($this->empresa->fresh()->grupo_id)->toBe($existente->id);

    $this->actingAs($admin)->post("{$this->base}/grupo/trazer");
    expect($this->empresa->fresh()->grupo->nome)->toBe('Rede Nova')
        ->and(GrupoDeEmpresas::query()->count())->toBe(2);

    $this->actingAs($admin)->post("{$this->base}/grupo/trazer")->assertSessionHasErrors('grupo');
    expect($this->empresa->fresh()->grupo->nome)->toBe('Rede Nova');

    Http::assertNotSent(fn (Request $r) => $r->method() !== 'GET');
});

it('tests and syncs the connection of the subsystem linked inside the system', function () {
    $conectus = Contratacao::query()->create([
        'empresa_id' => $this->empresa->id, 'sistema_id' => sistemaDaCarga('conectus')->id, 'dentro_de_id' => $this->encorpus->id,
        'identificador' => 'alfa-cnx', 'ligado' => true, 'situacao_da_ativacao' => SituacaoDaAtivacao::Ativada,
    ]);
    Http::fake([
        'encorpus.test/ecossistema/v1/empresas/alfa/dominios' => Http::response(dominiosDoEncorpus()),
        'encorpus.test/ecossistema/v1/empresas/alfa/grupo' => Http::response(['nome' => null, 'outras' => [], 'usuarios' => 0, 'grupos' => []]),
        'encorpus.test/ecossistema/v1/empresas/alfa/conectus/testar' => Http::response(['ok' => false, 'mensagem' => 'O Conectus recusou o token.']),
        'encorpus.test/ecossistema/v1/empresas/alfa/conectus/sincronizar' => Http::response(['ok' => true, 'contatos' => 12, 'erros' => 0, 'usuarios' => 2]),
    ]);

    $this->actingAs(administrador())->getJson("{$this->base}/plataforma")->assertJsonPath('conexoes', [['id' => $conectus->id, 'nome' => 'Conectus']]);
    $this->actingAs(administrador())->post("{$this->base}/conexoes/{$conectus->id}/testar")
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'O Conectus recusou o token.']);
    $this->actingAs(administrador())->post("{$this->base}/conexoes/{$conectus->id}/sincronizar")
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Sincronização feita. 12 contato(s) enviados.']);

    $this->actingAs(administrador())->post("{$this->base}/conexoes/{$this->encorpus->id}/testar")->assertNotFound();
});

it('reads Coolify and applies it from the system page', function () {
    $sistema = sistemaDaCarga('encorpus');
    Http::fake([
        'encorpus.test/ecossistema/v1/coolify/estado' => Http::response(['configurado' => true, 'deploy_pendente_desde' => '2026-12-16T10:00:00-03:00', 'host_da_plataforma' => 'plataforma.test', 'aguardando_deploy' => 2, 'manuais' => 0]),
        'encorpus.test/ecossistema/v1/coolify/aplicar' => Http::sequence()
            ->push(['ok' => true, 'mensagem' => 'Deploy pedido ao Coolify.'])
            ->push(['mensagem' => 'O deploy não foi pedido: o Coolify recusou o token.'], 502),
    ]);

    $this->actingAs(suporte())->getJson("/sistemas/{$sistema->id}/coolify")->assertOk()
        ->assertJsonPath('disponivel', true)->assertJsonPath('aguardando_deploy', 2);

    $this->actingAs(administrador())->post("/sistemas/{$sistema->id}/coolify/aplicar")->assertSessionHas('toast', ['type' => 'success', 'message' => 'Deploy pedido ao Coolify.']);
    $this->actingAs(administrador())->post("/sistemas/{$sistema->id}/coolify/aplicar")
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'Encorpus: O deploy não foi pedido: o Coolify recusou o token.']);

    expect(Registro::query()->where('acao', 'sistema.coolify_aplicado')->count())->toBe(1)
        ->and(Registro::query()->where('acao', 'sistema.coolify_falhou')->count())->toBe(1);

    $conectus = sistemaDaCarga('conectus');
    $this->actingAs(suporte())->getJson("/sistemas/{$conectus->id}/coolify")->assertExactJson(['disponivel' => false]);
    $this->actingAs(administrador())->post("/sistemas/{$conectus->id}/coolify/aplicar")->assertNotFound();
});

it('lists the assistant questions of every company with the company as a link', function () {
    $sistema = sistemaDaCarga('encorpus');
    Http::fake(['encorpus.test/ecossistema/v1/assistente/perguntas*' => Http::response([
        'perguntas' => [['codigo' => 'c1', 'em' => '2026-12-15T10:00:00-03:00', 'tipo' => 'ajuda', 'pergunta' => 'Como emito a nota?', 'respondida' => false, 'consultas' => [], 'avaliacao' => null, 'empresa' => ['identificador' => 'alfa', 'nome' => 'Alfa']]],
        'dias' => 90,
        'empresas' => [['identificador' => 'alfa', 'nome' => 'Alfa']],
    ])]);

    $this->actingAs(suporte())->get("/sistemas/{$sistema->id}/assistente?empresa=alfa")->assertOk()
        ->assertInertia(fn ($p) => $p->component('sistemas/Assistente')
            ->where('perguntas.0.empresaId', $this->empresa->id)
            ->where('dias', 90)
            ->where('filtro', 'alfa')
            ->where('erro', null));

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/assistente/perguntas?empresa=alfa'));
    $this->actingAs(suporte())->get('/sistemas/'.sistemaDaCarga('conectus')->id.'/assistente')->assertNotFound();
});

it('shows the system records with its paging and sorting, without the API calls unless asked, and the tab in Records', function () {
    $sistema = sistemaDaCarga('encorpus');
    Http::fake(['encorpus.test/ecossistema/v1/registros*' => Http::response([
        'registros' => [['id' => 9, 'em' => '2026-12-15T10:00:00-03:00', 'quem' => 'Ecossistema', 'origem' => 'ecossistema', 'acao' => 'adicionou_dominio', 'acao_rotulo' => 'Adicionou um domínio', 'descricao' => 'Domínio portal.alfa.com.br.', 'empresa' => ['identificador' => 'alfa', 'nome' => 'Alfa']]],
        'pagina' => ['current_page' => 2, 'last_page' => 3, 'per_page' => 25, 'total' => 60, 'from' => 26, 'to' => 50],
        'lista' => ['prefixo' => '', 'ordenar' => 'acao', 'sentido' => 'desc', 'porPagina' => 25, 'porPaginaPadrao' => 50, 'opcoes' => [25, 50, 100], 'colunas' => ['em', 'acao', 'quem']],
        'empresas' => [['identificador' => 'alfa', 'nome' => 'Alfa']],
    ])]);

    $this->actingAs(suporte())->get("/registros/sistemas/{$sistema->id}?ordenar=acao&sentido=desc&pagina=2&por_pagina=25&empresa=alfa")->assertOk()
        ->assertInertia(fn ($p) => $p->component('RegistrosDoSistema')
            ->where('registros.0.empresaId', $this->empresa->id)
            ->where('pagina.total', 60)
            ->where('lista.ordenar', 'acao')
            ->where('filtros', ['empresa' => 'alfa', 'chamadas' => false])
            ->where('sistemas', [['id' => $sistema->id, 'nome' => 'Encorpus']]));

    Http::assertSent(function (Request $r) {
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

        return $q === ['ordenar' => 'acao', 'sentido' => 'desc', 'pagina' => '2', 'por_pagina' => '25', 'empresa' => 'alfa', 'chamadas' => '0'];
    });

    $this->actingAs(suporte())->get('/registros')->assertInertia(fn ($p) => $p->where('sistemas', [['id' => $sistema->id, 'nome' => 'Encorpus']]));
    $this->actingAs(suporte())->get('/registros/sistemas/'.sistemaDaCarga('conectus')->id)->assertNotFound();
});
