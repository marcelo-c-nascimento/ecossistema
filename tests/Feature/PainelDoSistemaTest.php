<?php

use App\Enums\SituacaoDaAtivacao;
use App\Jobs\ExecutarAtivacao;
use App\Models\Ativacao;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\Registro;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

/*
 * O painel de um sistema na ficha da empresa (Empresas › a empresa › Sistemas): o primeiro
 * administrador salvo, a ativação na fila, o endereço de acesso e os administradores atuais.
 */

beforeEach(function () {
    configurarApis();
    Sleep::fake();
});

/** @return array{0: Empresa, 1: Contratacao} */
function empresaComEncorpusNoPainel(bool $ativada = false): array
{
    $empresa = Empresa::factory()->create(['nome' => 'Clínica Beta']);
    $encorpus = Contratacao::query()->create([
        'empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('encorpus')->id, 'identificador' => 'beta', 'ligado' => true,
        'situacao_da_ativacao' => $ativada ? SituacaoDaAtivacao::Ativada : SituacaoDaAtivacao::NaoAtivada,
    ]);

    return [$empresa, $encorpus];
}

/** O Encorpus de mentira para a ativação (cria já ativa). */
function encorpusDeMentiraNoPainel(): void
{
    Http::fake([
        'encorpus.test/ecossistema/v1/empresas/beta/administradores/7' => Http::response(['administrador' => ['id' => 7, 'nome' => 'Pessoa Um', 'email' => 'novo@beta.test', 'situacao' => 'convidado', 'ultimo_acesso_em' => null]]),
        'encorpus.test/ecossistema/v1/empresas/beta/administradores' => function (Request $r) {
            if ($r->method() === 'POST') {
                return $r['email'] === 'repetido@beta.test'
                    ? Http::response(['mensagem' => 'Este e-mail já é usado nesta clínica.'], 422)
                    : Http::response(['administrador' => ['id' => 8, 'nome' => $r['nome'], 'email' => $r['email'], 'situacao' => 'convidado', 'ultimo_acesso_em' => null]], 201);
            }

            return Http::response(['administradores' => [
                ['id' => 7, 'nome' => 'Pessoa Um', 'email' => 'um@beta.test', 'situacao' => 'ativo', 'ultimo_acesso_em' => '2026-12-10T10:00:00-03:00'],
            ]]);
        },
        'encorpus.test/ecossistema/v1/empresas/beta' => Http::response(empresaDaApi('beta', 'Clínica Beta', ['enderecos' => ['principal' => 'https://beta.encorpus.test/', 'avisos' => null]])),
    ]);
}

function comAdministradoresNoEstado(bool $tem = true): void
{
    sistemaDaCarga('encorpus')->update(['estado' => ['versao' => 'v1', 'caracteristicas' => ['administradores' => $tem]]]);
}

it('keeps the first administrator saved with "Salvar" on the screen and uses it to activate', function () {
    [$empresa, $encorpus] = empresaComEncorpusNoPainel();
    encorpusDeMentiraNoPainel();
    $admin = administrador();

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$encorpus->id}", [
        'identificador' => 'beta', 'demonstracao' => false, 'administrador' => ['nome' => 'Pessoa Adm', 'email' => 'adm@beta.test'],
    ])->assertSessionHasNoErrors();

    $this->actingAs($admin)->get("/empresas/{$empresa->id}")->assertInertia(fn ($p) => $p
        ->where('sistemas.0.administrador', ['nome' => 'Pessoa Adm', 'email' => 'adm@beta.test']));

    // Salvar de novo sem o administrador (só o identificador) não apaga o que foi salvo.
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$encorpus->id}", ['identificador' => 'beta'])->assertSessionHasNoErrors();
    expect($encorpus->refresh()->administrador)->toBe(['nome' => 'Pessoa Adm', 'email' => 'adm@beta.test']);

    // "Ativar" sem mandar o administrador usa o que foi salvo.
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/ativar", ['identificador' => 'beta'])->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/beta')
        && $r['administrador'] === ['nome' => 'Pessoa Adm', 'email' => 'adm@beta.test']);
    expect($encorpus->refresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Ativada);
    expect(Registro::query()->where('acao', 'empresa.contratacao_alterada')->get()->every(fn (Registro $r) => ! str_contains(json_encode($r->detalhes) ?: '', 'adm@beta.test')))->toBeTrue();
});

it('still requires the first administrator to activate when nothing was saved', function () {
    [$empresa, $encorpus] = empresaComEncorpusNoPainel();
    encorpusDeMentiraNoPainel();

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/ativar", ['identificador' => 'beta'])
        ->assertSessionHasErrors('administrador.email');
    Http::assertNothingSent();
});

it('queues the activation so the screen follows each step live', function () {
    Queue::fake();
    [$empresa, $encorpus] = empresaComEncorpusNoPainel();
    encorpusDeMentiraNoPainel();
    $admin = administrador();

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/ativar", [
        'identificador' => 'beta', 'administrador' => ['nome' => 'Pessoa Adm', 'email' => 'adm@beta.test'],
    ])->assertSessionHasNoErrors();

    Queue::assertPushed(ExecutarAtivacao::class, 1);
    Http::assertNothingSent();

    // Enquanto a fila não rodou, a tela mostra os passos pendentes (e se atualiza sozinha).
    $this->actingAs($admin)->get("/empresas/{$empresa->id}")->assertInertia(fn ($p) => $p
        ->where('sistemas.0.situacao', 'em_andamento')
        ->where('sistemas.0.ativacao.passos.0.situacao', 'pendente'));

    $ativacao = Ativacao::query()->where('contratacao_id', $encorpus->id)->firstOrFail();
    app()->call([new ExecutarAtivacao($ativacao->id), 'handle']);

    expect($ativacao->refresh()->situacao)->toBe('feita')
        ->and($encorpus->refresh()->endereco)->toBe('https://beta.encorpus.test');
});

it('marks the activation as failed when the queue process does not finish it', function () {
    [$empresa, $encorpus] = empresaComEncorpusNoPainel();
    $encorpus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::EmAndamento]);
    $ativacao = Ativacao::query()->create(['contratacao_id' => $encorpus->id, 'situacao' => 'em_andamento', 'passos' => [], 'dados' => []]);

    (new ExecutarAtivacao($ativacao->id))->failed(new RuntimeException('caiu'));

    expect($ativacao->refresh()->situacao)->toBe('falhou')
        ->and($encorpus->refresh()->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::Falhou)
        ->and($encorpus->podeTentarDeNovo())->toBeTrue();
});

it('shows the access address the system informs next to the identifier', function () {
    [$empresa, $encorpus] = empresaComEncorpusNoPainel(ativada: true);
    $encorpus->update(['endereco' => 'https://beta.encorpus.test']);

    $this->actingAs(suporte())->get("/empresas/{$empresa->id}")->assertInertia(fn ($p) => $p
        ->where('sistemas.0.endereco', 'https://beta.encorpus.test')
        ->where('sistemas.0.administrador', null));
});

it('lists the current administrators of an activated system that has them', function () {
    [$empresa, $encorpus] = empresaComEncorpusNoPainel(ativada: true);
    encorpusDeMentiraNoPainel();
    comAdministradoresNoEstado();

    $this->actingAs(suporte())->getJson("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/administradores")
        ->assertOk()
        ->assertJsonPath('administradores.0.id', 7)
        ->assertJsonPath('administradores.0.situacao', 'ativo');

    $this->actingAs(suporte())->get("/empresas/{$empresa->id}")->assertInertia(fn ($p) => $p->where('sistemas.0.sistema.temAdministradores', true));
});

it('hides the administrators when the system does not have them or is not activated', function () {
    [$empresa, $encorpus] = empresaComEncorpusNoPainel(ativada: true);
    encorpusDeMentiraNoPainel();
    comAdministradoresNoEstado(false);

    $this->actingAs(administrador())->getJson("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/administradores")->assertNotFound();

    comAdministradoresNoEstado();
    $encorpus->update(['situacao_da_ativacao' => SituacaoDaAtivacao::NaoAtivada]);
    $this->actingAs(administrador())->getJson("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/administradores")->assertNotFound();
    Http::assertNothingSent();
});

it('creates a new administrator, which gets the invitation, and records it', function () {
    [$empresa, $encorpus] = empresaComEncorpusNoPainel(ativada: true);
    encorpusDeMentiraNoPainel();
    comAdministradoresNoEstado();

    $this->actingAs(suporte())->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/administradores", ['nome' => 'Pessoa Dois', 'email' => 'dois@beta.test'])
        ->assertForbidden();

    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/administradores", ['nome' => 'Pessoa Dois', 'email' => 'dois@beta.test'])
        ->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/empresas/beta/administradores')
        && $r['nome'] === 'Pessoa Dois' && $r['email'] === 'dois@beta.test');
    expect(Registro::query()->where('acao', 'empresa.administrador_criado')->value('descricao'))->toContain('Pessoa Dois');

    // O e-mail já usado volta com a mensagem do sistema.
    $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/administradores", ['nome' => 'Outra', 'email' => 'repetido@beta.test'])
        ->assertSessionHasErrors(['email' => 'Encorpus: Este e-mail já é usado nesta clínica.']);
    expect(Registro::query()->where('acao', 'empresa.administrador_falhou')->exists())->toBeTrue();
});

it('changes the e-mail of one administrator, resending the invitation, and records it', function () {
    [$empresa, $encorpus] = empresaComEncorpusNoPainel(ativada: true);
    encorpusDeMentiraNoPainel();
    comAdministradoresNoEstado();

    $this->actingAs(administrador())->put("/empresas/{$empresa->id}/sistemas/{$encorpus->id}/administradores/7", ['email' => 'novo@beta.test'])
        ->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/empresas/beta/administradores/7') && $r->data() === ['email' => 'novo@beta.test']);
    Http::assertSentCount(1);
    expect(Registro::query()->where('acao', 'empresa.administrador_email_trocado')->exists())->toBeTrue();
});
