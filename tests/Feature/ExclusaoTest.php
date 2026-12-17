<?php

use App\Enums\SituacaoDaAtivacao;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\Exclusao;
use App\Models\Registro;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * A exclusão de verdade (Etapa 3, contrato seção 3): a prévia de cada sistema, a confirmação forte,
 * a ordem (serviços e subsistemas antes do hospedeiro), o "Tentar de novo" do passo que parou e a
 * empresa só sumindo do Ecossistema quando todos os sistemas confirmaram.
 */

beforeEach(function () {
    configurarApis();
});

/**
 * A empresa com o Encorpus ativado e, dentro dele, o Conectus e o Suporte ativados.
 *
 * @return array{0: Empresa, 1: Contratacao, 2: Contratacao, 3: Contratacao}
 */
function empresaParaExcluir(): array
{
    $empresa = Empresa::factory()->create(['nome' => 'Clínica Beta']);
    $encorpus = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('encorpus')->id, 'identificador' => 'beta', 'ligado' => true, 'situacao_da_ativacao' => SituacaoDaAtivacao::Ativada]);
    $conectus = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('conectus')->id, 'dentro_de_id' => $encorpus->id, 'identificador' => 'beta-cnx', 'ligado' => true, 'situacao_da_ativacao' => SituacaoDaAtivacao::Ativada, 'credenciais' => ['token' => 'cnx_x', 'segredo_dos_avisos' => 'whsec_x']]);
    $suporte = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('suporte')->id, 'dentro_de_id' => $encorpus->id, 'ligado' => true, 'situacao_da_ativacao' => SituacaoDaAtivacao::Ativada]);

    return [$empresa, $encorpus, $conectus, $suporte];
}

/**
 * Os sistemas de mentira da exclusão. $falhar: os pedidos ("MÉTODO /caminho") que respondem 500;
 * $ausentes: os que respondem 404 (a empresa já não está lá).
 *
 * @param  list<string>  $falhar
 * @param  list<string>  $ausentes
 */
function sistemasQueExcluem(array $falhar = [], array $ausentes = []): void
{
    $GLOBALS['exclusaoFalhar'] = $falhar;
    $GLOBALS['exclusaoAusentes'] = $ausentes;

    Http::fake(function (Request $r) {
        $chave = $r->method().' '.parse_url($r->url(), PHP_URL_PATH);

        if (in_array($chave, $GLOBALS['exclusaoFalhar'], true)) {
            return Http::response(['mensagem' => 'O sistema caiu.'], 500);
        }

        if (in_array($chave, $GLOBALS['exclusaoAusentes'], true)) {
            return Http::response(['mensagem' => 'Não há.'], 404);
        }

        return match (true) {
            $r->method() === 'GET' && str_ends_with($chave, '/empresas/beta/exclusao') => Http::response(['itens' => [['descricao' => 'Banco de dados da clínica', 'quantidade' => null], ['descricao' => 'Pessoas cadastradas', 'quantidade' => 164]]]),
            $r->method() === 'GET' && str_ends_with($chave, '/empresas/beta-cnx/exclusao') => Http::response(['itens' => [['descricao' => 'Contatos', 'quantidade' => 12]]]),
            $r->method() === 'GET' && str_contains($chave, '/servicos/suporte/exclusao') => Http::response(['itens' => [['descricao' => 'Chamados de suporte', 'quantidade' => 3]]]),
            $r->method() === 'POST' && str_ends_with($chave, '/exclusao') => Http::response(['excluida' => true]),
            $chave === 'DELETE /ecossistema/v1/empresas/beta/conectus' => Http::response(['identificador' => 'beta']),
            default => Http::response(['mensagem' => "Rota de teste desconhecida: {$chave}"], 404),
        };
    });
}

/** @return list<string> os pedidos que mudam algo, na ordem */
function pedidosQueApagam(): array
{
    return collect(Http::recorded())->map(fn ($par) => $par[0])
        ->filter(fn (Request $r) => $r->method() !== 'GET')
        ->map(fn (Request $r) => $r->method().' '.$r->url())->values()->all();
}

it('shows what will be deleted in each system, only to the administrator role', function () {
    [$empresa] = empresaParaExcluir();
    sistemasQueExcluem();

    $this->actingAs(suporte())->getJson("/empresas/{$empresa->id}/exclusao")->assertForbidden();

    $previa = $this->actingAs(administrador())->getJson("/empresas/{$empresa->id}/exclusao")->assertOk();
    $previa->assertJsonPath('empresa.codigo', $empresa->codigo)
        ->assertJsonPath('passos.*.nome', [
            'Apagar Suporte da empresa em Encorpus',
            'Tirar a conexão de Conectus em Encorpus',
            'Apagar a empresa beta-cnx em Conectus (dentro de Encorpus)',
            'Apagar a empresa beta em Encorpus',
        ])
        ->assertJsonPath('passos.0.itens', [
            ['descricao' => 'Encorpus: Chamados de suporte', 'quantidade' => 3],
            ['descricao' => 'Conectus: Chamados de suporte', 'quantidade' => 3],
        ])
        ->assertJsonPath('passos.3.itens.1', ['descricao' => 'Encorpus: Pessoas cadastradas', 'quantidade' => 164]);

    // A prévia só pergunta: nada é apagado.
    expect(pedidosQueApagam())->toBe([]);
});

it('only starts after typing EXCLUIR and the company code, and never for the support role', function () {
    [$empresa] = empresaParaExcluir();
    sistemasQueExcluem();
    $admin = administrador();

    $this->actingAs(suporte())->post("/empresas/{$empresa->id}/exclusao", ['palavra' => 'EXCLUIR', 'codigo' => $empresa->codigo])->assertForbidden();
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/exclusao", ['palavra' => 'excluir', 'codigo' => $empresa->codigo])->assertSessionHasErrors('palavra');
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/exclusao", ['palavra' => 'EXCLUIR', 'codigo' => '9999'])->assertSessionHasErrors('codigo');

    expect(Exclusao::query()->count())->toBe(0);
    Http::assertNothingSent();
});

it('deletes the company in every system, services and subsystems before the host, and only then in the Ecossystem', function () {
    [$empresa] = empresaParaExcluir();
    sistemasQueExcluem();

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/exclusao", ['palavra' => 'EXCLUIR', 'codigo' => $empresa->codigo])
        ->assertSessionHasNoErrors();

    expect(pedidosQueApagam())->toBe([
        'POST http://encorpus.test/ecossistema/v1/empresas/beta/servicos/suporte/exclusao',
        'POST http://conectus.test/api/ecossistema/v1/empresas/beta-cnx/servicos/suporte/exclusao',
        'DELETE http://encorpus.test/ecossistema/v1/empresas/beta/conectus',
        'POST http://conectus.test/api/ecossistema/v1/empresas/beta-cnx/exclusao',
        'POST http://encorpus.test/ecossistema/v1/empresas/beta/exclusao',
    ]);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/empresas/beta/exclusao') && $r->method() === 'POST' && $r['confirmar'] === 'beta');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/empresas/beta-cnx/exclusao') && $r['confirmar'] === 'beta-cnx');

    $exclusao = Exclusao::query()->sole();
    expect(Empresa::query()->whereKey($empresa->id)->exists())->toBeFalse()
        ->and(Contratacao::query()->count())->toBe(0)
        ->and($exclusao->situacao)->toBe('feita')
        ->and($exclusao->empresa_id)->toBeNull()
        ->and(Registro::query()->where('acao', 'exclusao.passo_feito')->count())->toBe(4)
        ->and(Registro::query()->where('acao', 'empresa.excluida')->exists())->toBeTrue()
        ->and(Registro::query()->get()->toJson())->not->toContain('cnx_x');
});

it('stops where a system failed, keeps the company, and tries again from that step', function () {
    [$empresa, $encorpus, $conectus] = empresaParaExcluir();
    sistemasQueExcluem(falhar: ['POST /ecossistema/v1/empresas/beta/exclusao']);
    $admin = administrador();

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/exclusao", ['palavra' => 'EXCLUIR', 'codigo' => $empresa->codigo])->assertSessionHasNoErrors();

    $exclusao = Exclusao::query()->sole();
    expect($exclusao->situacao)->toBe('falhou')
        ->and(collect($exclusao->passos)->pluck('situacao')->all())->toBe(['feito', 'feito', 'feito', 'falhou'])
        ->and($exclusao->passos[3]['mensagem'])->toBe('Encorpus: O sistema caiu.')
        ->and(Empresa::query()->whereKey($empresa->id)->exists())->toBeTrue()
        // O Conectus já não tem a empresa: a contratação dele volta a "não ativada", sem credenciais.
        ->and($conectus->fresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::NaoAtivada)
        ->and($conectus->fresh()->credenciais)->toBeNull()
        ->and($encorpus->fresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada);

    // A tela mostra onde parou e o "Tentar de novo".
    $this->actingAs($admin)->get("/empresas/{$empresa->id}")->assertInertia(fn ($p) => $p
        ->where('exclusao.situacao', 'falhou')->where('exclusao.podeTentarDeNovo', true)->where('exclusao.passos.3.sistema', 'Encorpus'));
    $this->actingAs($admin)->getJson("/exclusoes/{$exclusao->id}")->assertOk()->assertJsonPath('passos.3.situacao', 'falhou');

    // Tentar de novo: só o passo que parou.
    $GLOBALS['exclusaoFalhar'] = [];
    $antes = count(pedidosQueApagam());
    $this->actingAs($admin)->post("/exclusoes/{$exclusao->id}/tentar-de-novo")->assertSessionHasNoErrors();

    expect(array_slice(pedidosQueApagam(), $antes))->toBe(['POST http://encorpus.test/ecossistema/v1/empresas/beta/exclusao'])
        ->and($exclusao->fresh()->situacao)->toBe('feita')
        ->and(Empresa::query()->whereKey($empresa->id)->exists())->toBeFalse()
        ->and(Registro::query()->where('acao', 'exclusao.falhou')->exists())->toBeTrue()
        ->and(Registro::query()->where('acao', 'exclusao.tentar_de_novo')->exists())->toBeTrue();
});

it('counts a company the system no longer has as already deleted', function () {
    [$empresa] = empresaParaExcluir();
    sistemasQueExcluem(ausentes: [
        'POST /api/ecossistema/v1/empresas/beta-cnx/servicos/suporte/exclusao',
        'POST /api/ecossistema/v1/empresas/beta-cnx/exclusao',
        'POST /ecossistema/v1/empresas/beta/exclusao',
    ]);

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/exclusao", ['palavra' => 'EXCLUIR', 'codigo' => $empresa->codigo]);

    expect(Exclusao::query()->sole()->situacao)->toBe('feita')
        ->and(Exclusao::query()->sole()->passos[3]['mensagem'])->toBe('Encorpus: já não estava lá.')
        ->and(Empresa::query()->whereKey($empresa->id)->exists())->toBeFalse();
});

it('takes an activated system out of the company by deleting it there and in what is inside it, keeping the company', function () {
    [$empresa, $encorpus] = empresaParaExcluir();
    $outro = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('conectus')->id, 'identificador' => 'beta-loja', 'ligado' => true, 'situacao_da_ativacao' => SituacaoDaAtivacao::Ativada]);
    sistemasQueExcluem();
    $admin = administrador();

    $this->actingAs($admin)->getJson("/empresas/{$empresa->id}/exclusao?contratacao={$outro->id}")
        ->assertOk()->assertJsonPath('alvo', 'Conectus')->assertJsonPath('passos.*.nome', ['Apagar a empresa beta-loja em Conectus']);

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/exclusao", ['palavra' => 'EXCLUIR', 'codigo' => $empresa->codigo, 'contratacao' => $outro->id])->assertSessionHasNoErrors();

    expect(pedidosQueApagam())->toBe(['POST http://conectus.test/api/ecossistema/v1/empresas/beta-loja/exclusao'])
        ->and(Contratacao::query()->whereKey($outro->id)->exists())->toBeFalse()
        ->and(Empresa::query()->whereKey($empresa->id)->exists())->toBeTrue()
        ->and($encorpus->fresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada)
        ->and(Registro::query()->where('acao', 'empresa.sistema_retirado')->exists())->toBeTrue();

    // A contratação de outra empresa não entra.
    $outraEmpresa = Empresa::factory()->create();
    $this->actingAs($admin)->getJson("/empresas/{$outraEmpresa->id}/exclusao?contratacao={$encorpus->id}")->assertNotFound();
});

it('takes Encorpus out with the services and subsystems inside it, in order', function () {
    [$empresa, $encorpus] = empresaParaExcluir();
    sistemasQueExcluem();

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/exclusao", ['palavra' => 'EXCLUIR', 'codigo' => $empresa->codigo, 'contratacao' => $encorpus->id]);

    expect(pedidosQueApagam())->toHaveCount(5)
        ->and(pedidosQueApagam()[4])->toBe('POST http://encorpus.test/ecossistema/v1/empresas/beta/exclusao')
        ->and(Contratacao::query()->where('empresa_id', $empresa->id)->count())->toBe(0)
        ->and(Empresa::query()->whereKey($empresa->id)->exists())->toBeTrue();
});

it('removes what was never activated without calling any system', function () {
    $empresa = Empresa::factory()->create();
    Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('encorpus')->id, 'identificador' => 'gama', 'ligado' => true, 'situacao_da_ativacao' => SituacaoDaAtivacao::Antiga]);
    Http::fake();
    $admin = administrador();

    $this->actingAs($admin)->getJson("/empresas/{$empresa->id}/exclusao")->assertOk()->assertJsonPath('passos', [])->assertJsonPath('soNoEcossistema', ['Encorpus']);
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/exclusao", ['palavra' => 'EXCLUIR', 'codigo' => $empresa->codigo])->assertRedirect('/empresas');

    expect(Empresa::query()->whereKey($empresa->id)->exists())->toBeFalse();
    Http::assertNothingSent();
});

it('refuses to delete while an activation is running', function () {
    [$empresa, , $conectus] = empresaParaExcluir();
    $conectus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::EmAndamento]);
    sistemasQueExcluem();

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/exclusao", ['palavra' => 'EXCLUIR', 'codigo' => $empresa->codigo])
        ->assertSessionHasErrors(['exclusao' => 'Há uma ativação em andamento: espere terminar para excluir.']);

    expect(Exclusao::query()->count())->toBe(0);
    Http::assertNothingSent();
});
