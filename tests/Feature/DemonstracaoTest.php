<?php

use App\Enums\SituacaoDaAtivacao;
use App\Models\Contratacao;
use App\Models\ConversaoDeDemonstracao;
use App\Models\Empresa;
use App\Models\Registro;
use App\Support\Integracao\Provisionamento;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Converter em demonstração e tirar da demonstração depois da ativação (ou no sistema ligado do
 * jeito antigo): a prévia, a confirmação forte, a ordem dos passos em cada sistema (a marca antes
 * da base; zerar antes de desligar a marca), o selo acompanhando na hora, o "Tentar de novo" e os
 * registros com quem fez e a opção. Antes da ativação, a caixa com "Salvar" continua gravando.
 */

beforeEach(function () {
    configurarApis();
    Sleep::fake();
});

/**
 * A empresa com o Encorpus ativado e, dentro dele, o Conectus ativado e o Suporte.
 *
 * @return array{0: Empresa, 1: Contratacao, 2: Contratacao}
 */
function empresaParaDemonstrar(SituacaoDaAtivacao $situacao = SituacaoDaAtivacao::Ativada): array
{
    $empresa = Empresa::factory()->create(['nome' => 'Clínica Gama']);
    $encorpus = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('encorpus')->id, 'identificador' => 'gama', 'ligado' => true, 'situacao_da_ativacao' => $situacao]);
    $conectus = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('conectus')->id, 'dentro_de_id' => $encorpus->id, 'identificador' => 'gama-cnx', 'ligado' => true, 'situacao_da_ativacao' => $situacao]);
    Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('suporte')->id, 'dentro_de_id' => $encorpus->id, 'ligado' => true, 'situacao_da_ativacao' => $situacao]);

    return [$empresa, $encorpus, $conectus];
}

/**
 * Os sistemas de mentira: a marca, a base (o Encorpus roda depois da resposta e responde "em
 * andamento"; o Conectus, na hora) e o zerar. $falhar: os pedidos ("MÉTODO /caminho") que
 * respondem 500.
 *
 * @param  list<string>  $falhar
 */
function sistemasDaDemonstracao(array $falhar = []): void
{
    $GLOBALS['demonstracaoFalhar'] = $falhar;
    $GLOBALS['demonstracaoMarca'] = [];

    Http::fake(function (Request $r) {
        $caminho = (string) parse_url($r->url(), PHP_URL_PATH);
        $chave = $r->method().' '.$caminho;
        preg_match('#/empresas/([^/]+)/#', $caminho, $m);
        $id = $m[1] ?? '';
        $tarefa = fn (string $tipo, string $situacao) => ['tipo' => $tipo, 'situacao' => $situacao, 'mensagem' => $situacao === 'feita' ? 'Pronto.' : null, 'em' => now()->toIso8601String()];

        if (in_array($chave, $GLOBALS['demonstracaoFalhar'], true)) {
            return Http::response(['mensagem' => 'O sistema caiu.'], 500);
        }

        if ($r->method() === 'PUT' && str_ends_with($caminho, '/demonstracao')) {
            $GLOBALS['demonstracaoMarca'][$id] = $r['demonstracao'];

            return Http::response(['identificador' => $id, 'demonstracao' => $r['demonstracao'], 'tarefa' => null]);
        }

        $marca = $GLOBALS['demonstracaoMarca'][$id] ?? false;

        return match (true) {
            $r->method() === 'POST' && str_ends_with($caminho, '/demonstracao/base') => $id === 'gama'
                ? Http::response(['identificador' => $id, 'demonstracao' => $marca, 'tarefa' => $tarefa('base', 'em_andamento')], 202)
                : Http::response(['identificador' => $id, 'demonstracao' => $marca, 'tarefa' => $tarefa('base', 'feita')]),
            $r->method() === 'GET' && str_ends_with($caminho, '/demonstracao') => Http::response(['identificador' => $id, 'demonstracao' => $marca, 'tarefa' => $tarefa('base', 'feita')]),
            $r->method() === 'GET' && str_ends_with($caminho, '/zeramento') => Http::response(['itens' => [['descricao' => 'Pessoas cadastradas', 'quantidade' => 164]]]),
            $r->method() === 'POST' && str_ends_with($caminho, '/zeramento') => $r['confirmar'] === $id
                ? Http::response(['identificador' => $id, 'demonstracao' => $marca, 'tarefa' => $tarefa('zerar', 'feita')])
                : Http::response(['mensagem' => 'Confirme.'], 422),
            $r->method() === 'PUT' && preg_match('#/empresas/[^/]+$#', $caminho) === 1 => Http::response(['identificador' => $id, 'situacao' => 'ativa']),
            default => Http::response(['mensagem' => "Rota de teste desconhecida: {$chave}"], 404),
        };
    });
}

/** @return list<string> os pedidos que mudam algo, na ordem */
function pedidosDaDemonstracao(): array
{
    return collect(Http::recorded())->map(fn ($par) => $par[0])
        ->filter(fn (Request $r) => $r->method() !== 'GET')
        ->map(fn (Request $r) => $r->method().' '.parse_url($r->url(), PHP_URL_PATH))->values()->all();
}

it('shows what changes and, when zeroing, what each system deletes, only to the administrator role', function () {
    [$empresa, $encorpus] = empresaParaDemonstrar();
    sistemasDaDemonstracao();

    $this->actingAs(suporte())->getJson("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/demonstracao")->assertForbidden();

    $this->actingAs(administrador())->getJson("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/demonstracao")->assertOk()
        ->assertJsonPath('recusa', null)
        ->assertJsonPath('sistemas', ['Encorpus', 'Conectus (dentro de Encorpus)'])
        ->assertJsonPath('zeramento', []);

    $this->actingAs(administrador())->getJson("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/demonstracao?sentido=tirar")->assertOk()
        ->assertJsonPath('zeramento.*.sistema', ['Conectus (dentro de Encorpus)', 'Encorpus'])
        ->assertJsonPath('zeramento.1.itens.0', ['descricao' => 'Pessoas cadastradas', 'quantidade' => 164]);

    expect(pedidosDaDemonstracao())->toBe([]);
});

it('only starts after typing DEMONSTRAÇÃO and the company code, and never for the support role', function () {
    [$empresa, $encorpus] = empresaParaDemonstrar();
    sistemasDaDemonstracao();
    $admin = administrador();
    $url = "/empresas/{$empresa->id}/sistemas/{$encorpus->id}/demonstracao";

    $this->actingAs(suporte())->post($url, ['sentido' => 'converter', 'opcao' => 'com_base', 'palavra' => 'DEMONSTRAÇÃO', 'codigo' => $empresa->codigo])->assertForbidden();
    $this->actingAs($admin)->post($url, ['sentido' => 'converter', 'opcao' => 'com_base', 'palavra' => 'demonstracao', 'codigo' => $empresa->codigo])->assertSessionHasErrors('palavra');
    $this->actingAs($admin)->post($url, ['sentido' => 'converter', 'opcao' => 'com_base', 'palavra' => 'DEMONSTRAÇÃO', 'codigo' => '9999'])->assertSessionHasErrors('codigo');
    $this->actingAs($admin)->post($url, ['sentido' => 'converter', 'opcao' => 'zerar', 'palavra' => 'DEMONSTRAÇÃO', 'codigo' => $empresa->codigo])->assertSessionHasErrors('opcao');
    // Tirar sem estar em demonstração.
    $this->actingAs($admin)->post($url, ['sentido' => 'tirar', 'opcao' => 'manter', 'palavra' => 'REAL', 'codigo' => $empresa->codigo])->assertSessionHasErrors('demonstracao');

    expect(ConversaoDeDemonstracao::query()->count())->toBe(0);
    Http::assertNothingSent();
});

it('converts with the base: the mark in each system first, then the base, waiting for Encorpus, with the seal following and the records', function () {
    [$empresa, $encorpus, $conectus] = empresaParaDemonstrar();
    sistemasDaDemonstracao();
    $admin = administrador();

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/demonstracao", ['sentido' => 'converter', 'opcao' => 'com_base', 'palavra' => 'DEMONSTRAÇÃO', 'codigo' => $empresa->codigo])
        ->assertSessionHasNoErrors();

    expect(pedidosDaDemonstracao())->toBe([
        'PUT /ecossistema/v1/empresas/gama/demonstracao',
        'PUT /api/ecossistema/v1/empresas/gama-cnx/demonstracao',
        'POST /ecossistema/v1/empresas/gama/demonstracao/base',
        'POST /api/ecossistema/v1/empresas/gama-cnx/demonstracao/base',
    ]);

    $conversao = ConversaoDeDemonstracao::query()->sole();
    expect($conversao->situacao)->toBe('feita')
        ->and(collect($conversao->passos)->pluck('nome')->all())->toBe([
            'Ligar a demonstração em Encorpus',
            'Ligar a demonstração em Conectus (dentro de Encorpus)',
            'Inserir a base de demonstração em Encorpus',
            'Inserir a base de demonstração em Conectus (dentro de Encorpus)',
        ])
        ->and(collect($conversao->passos)->pluck('situacao')->unique()->all())->toBe(['feito'])
        ->and($encorpus->refresh()->demonstracao)->toBeTrue()
        ->and($conectus->refresh()->demonstracao)->toBeTrue();

    $final = Registro::query()->where('acao', 'demonstracao.convertida')->sole();
    expect($final->usuario_id)->toBe($admin->id)
        ->and($final->detalhes['opcao'])->toBe('com_base')
        ->and(Registro::query()->where('acao', 'demonstracao.confirmada')->sole()->detalhes['opcao'])->toBe('com_base');

    // O próximo envio ao sistema já leva a marca (o subsistema acompanha o principal).
    expect(Provisionamento::corpoDaEmpresa($encorpus->refresh())['demonstracao'])->toBeTrue()
        ->and(Provisionamento::corpoDaEmpresa($conectus->refresh()->load('dentroDe'))['demonstracao'])->toBeTrue();

    // A ficha mostra o selo e o botão de tirar.
    $this->actingAs($admin)->get("/empresas/{$empresa->id}")->assertInertia(fn (Assert $p) => $p
        ->where('sistemas.0.demonstracao', true)
        ->where('sistemas.0.podeConverter', true)
        ->where('sistemas.0.conversao.situacao', 'feita'));
    $this->actingAs($admin)->get('/empresas')->assertInertia(fn (Assert $p) => $p->where('empresas.0.sistemas.0.demonstracao', true));
});

it('takes it out zeroing: zeroes the subsystem then the host, and only then turns the mark off', function () {
    [$empresa, $encorpus, $conectus] = empresaParaDemonstrar();
    $encorpus->update(['demonstracao' => true]);
    $conectus->update(['demonstracao' => true]);
    sistemasDaDemonstracao();
    $url = "/empresas/{$empresa->id}/sistemas/{$encorpus->id}/demonstracao";

    // Zerar pede ZERAR (REAL é de manter).
    $this->actingAs(administrador())->post($url, ['sentido' => 'tirar', 'opcao' => 'zerar', 'palavra' => 'REAL', 'codigo' => $empresa->codigo])->assertSessionHasErrors('palavra');
    $this->actingAs(administrador())->post($url, ['sentido' => 'tirar', 'opcao' => 'zerar', 'palavra' => 'ZERAR', 'codigo' => $empresa->codigo])->assertSessionHasNoErrors();

    expect(pedidosDaDemonstracao())->toBe([
        'POST /api/ecossistema/v1/empresas/gama-cnx/zeramento',
        'POST /ecossistema/v1/empresas/gama/zeramento',
        'PUT /ecossistema/v1/empresas/gama/demonstracao',
        'PUT /api/ecossistema/v1/empresas/gama-cnx/demonstracao',
    ])
        ->and($encorpus->refresh()->demonstracao)->toBeFalse()
        ->and($conectus->refresh()->demonstracao)->toBeFalse()
        ->and(Registro::query()->where('acao', 'demonstracao.tirada')->sole()->detalhes['opcao'])->toBe('zerar');
});

it('takes it out keeping the data with REAL, without zeroing anything', function () {
    [$empresa, $encorpus] = empresaParaDemonstrar();
    $encorpus->update(['demonstracao' => true]);
    sistemasDaDemonstracao();

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/demonstracao", ['sentido' => 'tirar', 'opcao' => 'manter', 'palavra' => 'REAL', 'codigo' => $empresa->codigo])
        ->assertSessionHasNoErrors();

    expect(pedidosDaDemonstracao())->toBe([
        'PUT /ecossistema/v1/empresas/gama/demonstracao',
        'PUT /api/ecossistema/v1/empresas/gama-cnx/demonstracao',
    ])->and($encorpus->refresh()->demonstracao)->toBeFalse();
});

it('stops where a system failed, keeps what was done, and tries again from that step', function () {
    [$empresa, $encorpus, $conectus] = empresaParaDemonstrar();
    sistemasDaDemonstracao(['PUT /api/ecossistema/v1/empresas/gama-cnx/demonstracao']);
    $admin = administrador();

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/demonstracao", ['sentido' => 'converter', 'opcao' => 'sem_base', 'palavra' => 'DEMONSTRAÇÃO', 'codigo' => $empresa->codigo]);

    $conversao = ConversaoDeDemonstracao::query()->sole();
    expect($conversao->situacao)->toBe('falhou')
        ->and(collect($conversao->passos)->pluck('situacao')->all())->toBe(['feito', 'falhou'])
        ->and($encorpus->refresh()->demonstracao)->toBeTrue()
        ->and($conectus->refresh()->demonstracao)->toBeFalse()
        ->and(Registro::query()->where('acao', 'demonstracao.falhou')->exists())->toBeTrue();

    // Enquanto parada, não começa outra: tenta de novo do passo que parou.
    sistemasDaDemonstracao();
    $this->actingAs($admin)->post("/conversoes/{$conversao->id}/tentar-de-novo")->assertSessionHasNoErrors();

    expect(pedidosDaDemonstracao())->toBe(['PUT /api/ecossistema/v1/empresas/gama-cnx/demonstracao'])
        ->and($conversao->refresh()->situacao)->toBe('feita')
        ->and($conectus->refresh()->demonstracao)->toBeTrue();
    $this->actingAs($admin)->getJson("/conversoes/{$conversao->id}")->assertOk()->assertJsonPath('situacao', 'feita')->assertJsonPath('demonstracao', true);
});

it('converts a system linked the old way without adopting it, and refuses before the activation or inside a system', function () {
    [$empresa, $encorpus, $conectus] = empresaParaDemonstrar(SituacaoDaAtivacao::Antiga);
    sistemasDaDemonstracao();
    $admin = administrador();

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/demonstracao", ['sentido' => 'converter', 'opcao' => 'sem_base', 'palavra' => 'DEMONSTRAÇÃO', 'codigo' => $empresa->codigo])
        ->assertSessionHasNoErrors();

    // Só a marca: nenhum PUT da empresa (que adotaria).
    expect(pedidosDaDemonstracao())->toBe([
        'PUT /ecossistema/v1/empresas/gama/demonstracao',
        'PUT /api/ecossistema/v1/empresas/gama-cnx/demonstracao',
    ])
        ->and($encorpus->refresh()->demonstracao)->toBeTrue()
        ->and($encorpus->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Antiga);

    $this->actingAs($admin)->getJson("/empresas/{$empresa->id}/sistemas/{$conectus->id}/demonstracao")->assertOk()
        ->assertJsonPath('recusa', 'O subsistema e os serviços acompanham o sistema onde rodam: converta o sistema principal.');

    $nova = Contratacao::query()->create(['empresa_id' => Empresa::factory()->create()->id, 'sistema_id' => sistemaDaCarga('encorpus')->id, 'identificador' => 'nova', 'ligado' => true]);
    $this->actingAs($admin)->post("/empresas/{$nova->empresa_id}/sistemas/{$nova->id}/demonstracao", ['sentido' => 'converter', 'opcao' => 'sem_base', 'palavra' => 'DEMONSTRAÇÃO', 'codigo' => $nova->empresa->codigo])
        ->assertSessionHasErrors('demonstracao');
});

it('before the activation, the box is saved by Salvar and the subsystems follow the main system', function () {
    $empresa = Empresa::factory()->create(['nome' => 'Clínica Delta']);
    $encorpus = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('encorpus')->id, 'identificador' => 'delta', 'ligado' => true]);
    $conectus = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('conectus')->id, 'dentro_de_id' => $encorpus->id, 'identificador' => 'delta-cnx', 'ligado' => true]);

    $this->actingAs(administrador())->put("/empresas/{$empresa->id}/sistemas/{$encorpus->id}", ['identificador' => 'delta', 'demonstracao' => true])
        ->assertSessionHasNoErrors();

    expect($encorpus->refresh()->demonstracao)->toBeTrue()
        ->and($conectus->refresh()->demonstracao)->toBeTrue()
        ->and(Registro::query()->where('acao', 'empresa.contratacao_alterada')->sole()->detalhes['demonstracao'])->toBeTrue();
    Http::assertNothingSent();

    // Ligada do jeito antigo, a caixa não muda a demonstração (é a do sistema; muda pelo botão).
    $encorpus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Antiga, 'demonstracao' => false]);
    $this->actingAs(administrador())->put("/empresas/{$empresa->id}/sistemas/{$encorpus->id}", ['identificador' => 'delta', 'demonstracao' => true])->assertSessionHasNoErrors();
    expect($encorpus->refresh()->demonstracao)->toBeFalse();
});
