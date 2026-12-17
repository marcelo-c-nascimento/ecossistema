<?php

use App\Enums\SituacaoDaAtivacao;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\Registro;
use App\Support\Integracao\ClienteDoSistema;
use Illuminate\Http\Client\Request as PedidoHttp;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * As telas que eram do Painel MarkCel no Conectus: Serviços › Suporte e Enfeites, Sistemas ›
 * Conectus › Painel do Conectus e Empresas › a empresa › Sistemas › Painel do Conectus. Os dados
 * ficam no Conectus: as telas leem e mandam gravar pela API assinada (aqui, com o Http::fake).
 */

const API_DO_CONECTUS = 'http://conectus.test/api/ecossistema/v1/';

beforeEach(fn () => configurarApis());

/** A assinatura do pedido confere com o segredo do Conectus. */
function assinadoPeloEcossistema(PedidoHttp $pedido): bool
{
    $quando = (int) $pedido->header('X-Ecossistema-Timestamp')[0];

    return $pedido->header('X-Ecossistema-Assinatura')[0] === ClienteDoSistema::assinatura('segredo-do-conectus-0123456789', $quando, $pedido->body());
}

/** Uma lista de chamados como o Conectus devolve. */
function chamadosDoConectus(): array
{
    return [
        'chamados' => ['data' => [[
            'id' => 7, 'assunto' => 'Não abre a agenda', 'empresa' => 'Empresa Alfa', 'sistema' => 'Encorpus', 'aberto_por' => 'Pessoa Teste',
            'urgencia' => 'normal', 'urgencia_rotulo' => 'Normal', 'status' => 'aberto', 'status_rotulo' => 'Aberto', 'nao_lido' => true,
            'prazo_estourado' => false, 'prazo' => null, 'aberto_em' => now()->toIso8601String(), 'ultima_mensagem_em' => null,
        ]], 'current_page' => 1, 'last_page' => 1, 'from' => 1, 'to' => 1, 'total' => 1, 'per_page' => 50, 'prev_page_url' => null, 'next_page_url' => null],
        'lista' => ['prefixo' => '', 'ordenar' => null, 'sentido' => 'asc', 'porPagina' => 50, 'porPaginaPadrao' => 50, 'opcoes' => [25, 50, 100], 'colunas' => ['numero']],
        'filtros' => (object) [],
        'sistemas' => [], 'empresas' => [], 'statuses' => [['valor' => 'aberto', 'rotulo' => 'Aberto']], 'urgencias' => [],
    ];
}

/** A empresa com o Conectus ativado (o identificador dela no Conectus é "loja-alfa"). */
function empresaComConectus(SituacaoDaAtivacao $situacao = SituacaoDaAtivacao::Ativada): array
{
    $empresa = Empresa::factory()->create(['nome' => 'Empresa Alfa']);
    $contratacao = Contratacao::query()->create([
        'empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('conectus')->id,
        'identificador' => 'loja-alfa', 'ligado' => true, 'situacao_da_ativacao' => $situacao,
    ]);

    return [$empresa, $contratacao];
}

describe('Serviços › Suporte', function () {
    it('lists the tickets read from the Conectus, forwarding the filters and the order', function () {
        Http::fake([API_DO_CONECTUS.'servicos/suporte/chamados*' => Http::response(chamadosDoConectus())]);

        $this->actingAs(suporte())->get('/servicos/suporte?status=aberto&ordenar=numero&sentido=desc&outro=x')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('servicos/suporte/Index')
                ->where('chamados.total', 1)
                ->where('chamados.data.0.assunto', 'Não abre a agenda'));

        Http::assertSent(fn (PedidoHttp $r) => str_contains($r->url(), 'servicos/suporte/chamados?status=aberto&ordenar=numero&sentido=desc')
            && ! str_contains($r->url(), 'outro') && assinadoPeloEcossistema($r));
    });

    it('explains when the Conectus does not answer instead of showing half a screen', function () {
        Http::fake([API_DO_CONECTUS.'*' => Http::response(['mensagem' => 'Erro interno no Conectus.'], 500)]);

        $this->actingAs(administrador())->get('/servicos/suporte')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('conectus/SemResposta')->where('erro', 'Conectus: Erro interno no Conectus.'));
    });

    it('wins over the generic service page in the menu', function () {
        Http::fake([API_DO_CONECTUS.'*' => Http::response(chamadosDoConectus())]);

        $this->actingAs(administrador())->get('/servicos/suporte')->assertInertia(fn (Assert $p) => $p->component('servicos/suporte/Index'));
        $this->actingAs(administrador())->get('/servicos/enfeites')->assertInertia(fn (Assert $p) => $p->component('servicos/Enfeites'));
    });

    it('shows the conversation with the files served by the Ecossistema', function () {
        Http::fake([API_DO_CONECTUS.'servicos/suporte/chamados/7' => Http::response([
            'chamado' => [
                'id' => 7, 'assunto' => 'Não abre', 'empresa' => 'Empresa Alfa', 'conversa' => [[
                    'id' => 1, 'autor' => 'cliente', 'autor_nome' => 'Pessoa', 'texto' => 'Veja', 'status_novo' => null, 'quando' => now()->toIso8601String(),
                    'partes' => [['tipo' => 'texto', 'texto' => 'Veja'], ['tipo' => 'imagem', 'id' => 31, 'nome' => 'tela.png', 'url' => 'servicos/suporte/arquivos/31']],
                    'arquivos' => [['id' => 32, 'nome' => 'log.txt', 'tamanho' => 10, 'url' => 'servicos/suporte/arquivos/32']],
                ]],
            ],
            'statuses' => [], 'limites' => ['arquivos' => 10, 'megas' => 10],
        ])]);

        $this->actingAs(suporte())->get('/servicos/suporte/7')
            ->assertInertia(fn (Assert $p) => $p->component('servicos/suporte/Chamado')
                ->where('chamado.conversa.0.partes.1.url', '/servicos/suporte/arquivos/31')
                ->where('chamado.conversa.0.arquivos.0.url', '/servicos/suporte/arquivos/32'));
    });

    it('lets the Support role answer, sending the files in the signed body', function () {
        Http::fake([API_DO_CONECTUS.'servicos/suporte/chamados/7/mensagens' => Http::response(['mensagem' => 'Enviado. Quem abriu o chamado foi avisado.'])]);
        $quem = suporte(['nome' => 'Atendente Teste']);

        $this->actingAs($quem)->from('/servicos/suporte/7')->post('/servicos/suporte/7/mensagens', [
            'mensagem' => 'Resolvido [[imagem:0]]',
            'status' => 'resolvido',
            'arquivos' => [UploadedFile::fake()->createWithContent('log.txt', 'linha')],
            'imagens' => [UploadedFile::fake()->createWithContent('cola.png', 'png')],
        ])->assertRedirect('/servicos/suporte/7')->assertSessionHas('toast.type', 'success');

        Http::assertSent(fn (PedidoHttp $r) => $r->method() === 'POST' && assinadoPeloEcossistema($r)
            && $r['status'] === 'resolvido'
            && $r['arquivos'][0] === ['nome' => 'log.txt', 'conteudo' => base64_encode('linha')]
            && $r['imagens'][0]['nome'] === 'cola.png');
        expect(Registro::query()->where('acao', 'suporte.resposta')->sole())
            ->quem->toBe('Atendente Teste')
            ->descricao->toContain('#7');
    });

    it('brings the field errors of the Conectus back to the form', function () {
        Http::fake([API_DO_CONECTUS.'*' => Http::response(['mensagem' => 'Os dados enviados são inválidos: Celular inválido.', 'erros' => ['celular' => ['Celular inválido. Use o DDD, como (41) 99999-8888.']]], 422)]);

        $this->actingAs(administrador())->from('/servicos/suporte/configuracoes')
            ->put('/servicos/suporte/configuracoes', ['email' => null, 'celular' => '123', 'prazo_normal_horas' => 24, 'prazo_urgente_horas' => 4])
            ->assertRedirect('/servicos/suporte/configuracoes')
            ->assertSessionHasErrors(['celular' => 'Celular inválido. Use o DDD, como (41) 99999-8888.']);
        expect(Registro::query()->where('acao', 'suporte.configuracoes')->exists())->toBeFalse();
    });

    it('keeps the Support settings for the Administrator role', function () {
        Http::fake();

        $this->actingAs(suporte())->put('/servicos/suporte/configuracoes', ['prazo_normal_horas' => 24, 'prazo_urgente_horas' => 4])->assertForbidden();
        Http::assertNothingSent();
    });

    it('delivers the ticket files as the Conectus delivers them', function () {
        Http::fake([API_DO_CONECTUS.'servicos/suporte/arquivos/32?baixar=1' => Http::response('conteúdo', 200, ['Content-Type' => 'text/plain', 'Content-Disposition' => 'attachment; filename=log.txt'])]);

        $this->actingAs(suporte())->get('/servicos/suporte/arquivos/32?baixar=1')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=log.txt')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    });
});

describe('Serviços › Enfeites', function () {
    it('sends the piece image in the raw signed body, with the extension in the address', function () {
        Http::fake([API_DO_CONECTUS.'servicos/enfeites/datas/3/pecas/topo*' => Http::response(['mensagem' => 'Topo de Natal salvo.'])]);

        $this->actingAs(administrador())->from('/servicos/enfeites')
            ->post('/servicos/enfeites/datas/3/pecas/topo', ['arquivo' => UploadedFile::fake()->createWithContent('topo.PNG', 'bytes-da-imagem')])
            ->assertRedirect('/servicos/enfeites')->assertSessionHas('toast.message', 'Topo de Natal salvo.');

        Http::assertSent(fn (PedidoHttp $r) => str_ends_with($r->url(), 'servicos/enfeites/datas/3/pecas/topo?extensao=png')
            && $r->body() === 'bytes-da-imagem' && $r->hasHeader('Content-Type', 'application/octet-stream') && assinadoPeloEcossistema($r));
        expect(Registro::query()->where('acao', 'enfeites.peca')->exists())->toBeTrue();
    });

    it('opens the new date after including it', function () {
        Http::fake([API_DO_CONECTUS.'servicos/enfeites/datas' => Http::response(['mensagem' => 'Natal incluída.', 'data' => 9], 201)]);

        $this->actingAs(administrador())->post('/servicos/enfeites/datas', [
            'nome' => 'Natal', 'tipo' => 'natal', 'dias_antes' => 5, 'dias_depois' => 1, 'confete' => true, 'ligada' => true,
        ])->assertRedirect('/servicos/enfeites?data=9');
    });

    it('lets the Support role only look', function () {
        Http::fake();

        $this->actingAs(suporte())->put('/servicos/enfeites/transparencia', ['enfeites' => 10, 'fundo' => 20])->assertForbidden();
        $this->actingAs(suporte())->delete('/servicos/enfeites/datas/3')->assertForbidden();
        Http::assertNothingSent();
    });
});

describe('Sistemas › Conectus › Painel do Conectus', function () {
    it('only exists for the Conectus', function () {
        $this->actingAs(administrador())->get('/sistemas/'.sistemaDaCarga('encorpus')->id.'/painel')->assertNotFound();
    });

    it('links the panel from the Conectus page', function () {
        $conectus = sistemaDaCarga('conectus');

        $this->actingAs(suporte())->get("/sistemas/{$conectus->id}")
            ->assertInertia(fn (Assert $p) => $p->where('sistema.painel', "/sistemas/{$conectus->id}/painel"));
        $this->actingAs(suporte())->get('/sistemas/'.sistemaDaCarga('encorpus')->id)
            ->assertInertia(fn (Assert $p) => $p->where('sistema.painel', null));
    });

    it('reads only the tab that is open', function () {
        Http::fake([API_DO_CONECTUS.'whatsapp/provedor' => Http::response(['provedor' => ['endereco' => 'http://waha.test', 'chaveConfigurada' => true], 'comProvedorProprio' => 0])]);

        $this->actingAs(suporte())->get('/sistemas/'.sistemaDaCarga('conectus')->id.'/painel?aba=provedor')
            ->assertInertia(fn (Assert $p) => $p->component('conectus/Painel')->where('aba', 'provedor')->where('dados.provedor.chaveConfigurada', true));
        Http::assertSentCount(1);
    });

    it('shows the totals and the last actions on the home tab and sends the full list to the generic Registros tab', function () {
        Http::fake([API_DO_CONECTUS.'registros*' => Http::response(['registros' => [['id' => 1, 'em' => '2026-12-16T10:00:00-03:00', 'quem' => 'Ecossistema', 'origem' => 'ecossistema', 'acao' => 'ecossistema.whatsapp.provedor.salvar', 'acao_rotulo' => 'ecossistema.whatsapp.provedor.salvar', 'descricao' => 'PUT /api/ecossistema/v1/whatsapp/provedor (200)', 'empresa' => null]], 'pagina' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 8, 'total' => 1, 'from' => 1, 'to' => 1], 'empresas' => [], 'totais' => ['empresas' => 2, 'sistemas' => 1, 'numeros' => 3, 'usuarios' => 4, 'avisosComFalha' => 0]])]);
        $conectus = sistemaDaCarga('conectus');

        $this->actingAs(suporte())->get("/sistemas/{$conectus->id}/painel")
            ->assertInertia(fn (Assert $p) => $p->component('conectus/Painel')->where('aba', 'inicio')
                ->where('dados.totais.numeros', 3)->where('dados.registros.0.quem', 'Ecossistema')
                ->where('registros', "/registros/sistemas/{$conectus->id}"));
        Http::assertSent(fn ($pedido) => str_contains($pedido->url(), 'registros?chamadas=0&por_pagina=8'));
        // A aba própria saiu: ?aba=registros volta ao Início.
        $this->actingAs(suporte())->get("/sistemas/{$conectus->id}/painel?aba=registros")
            ->assertInertia(fn (Assert $p) => $p->where('aba', 'inicio'));
    });

    it('saves the WhatsApp provider with who saved it, without the key in the record', function () {
        Http::fake([API_DO_CONECTUS.'whatsapp/provedor' => Http::response(['mensagem' => 'Provedor do WhatsApp salvo.', 'tipo' => 'success'])]);
        $conectus = sistemaDaCarga('conectus');

        $this->actingAs(administrador(['nome' => 'Pessoa Admin']))
            ->put("/sistemas/{$conectus->id}/painel/provedor", ['endereco' => 'http://waha:3000', 'chave' => 'chave-nova-do-waha'])
            ->assertSessionHas('toast.message', 'Provedor do WhatsApp salvo.');

        Http::assertSent(fn (PedidoHttp $r) => $r['autor'] === 'Pessoa Admin' && $r['chave'] === 'chave-nova-do-waha');
        $registro = Registro::query()->where('acao', 'conectus.provedor')->sole();
        expect(json_encode($registro->toArray()))->not->toContain('chave-nova-do-waha');
    });

    it('shows a new token once, never in the record', function () {
        Http::fake([API_DO_CONECTUS.'sistemas-ligados/4/token' => Http::response(['mensagem' => 'Token gerado.', 'credencial' => ['tipo' => 'token', 'valor' => 'cnx_valor_de_teste']])]);
        $conectus = sistemaDaCarga('conectus');

        $this->actingAs(administrador())->post("/sistemas/{$conectus->id}/painel/sistemas-ligados/4/token")
            ->assertSessionHas('credencialNova', ['tipo' => 'token', 'valor' => 'cnx_valor_de_teste']);
        expect(json_encode(Registro::query()->get()->toArray()))->not->toContain('cnx_valor_de_teste');
        $this->actingAs(suporte())->post("/sistemas/{$conectus->id}/painel/sistemas-ligados/4/token")->assertForbidden();
    });
});

describe('Empresas › a empresa › Sistemas › Painel do Conectus', function () {
    it('opens from the Conectus of the company once it is active there', function () {
        [$empresa, $contratacao] = empresaComConectus();
        [$outra, $antes] = [Empresa::factory()->create(), null];
        $antes = Contratacao::query()->create(['empresa_id' => $outra->id, 'sistema_id' => sistemaDaCarga('conectus')->id, 'identificador' => 'loja-beta', 'ligado' => true]);

        $this->actingAs(suporte())->get("/empresas/{$empresa->id}")
            ->assertInertia(fn (Assert $p) => $p->where('sistemas.0.painel', "/empresas/{$empresa->id}/sistemas/{$contratacao->id}/painel"));
        $this->actingAs(suporte())->get("/empresas/{$outra->id}")
            ->assertInertia(fn (Assert $p) => $p->where('sistemas.0.painel', null));
        $this->actingAs(suporte())->get("/empresas/{$outra->id}/sistemas/{$antes->id}/painel")->assertStatus(409);
        $this->actingAs(suporte())->get("/empresas/{$outra->id}/sistemas/{$contratacao->id}/painel")->assertNotFound();
    });

    it('reads the company data by its identifier in the Conectus', function () {
        [$empresa, $contratacao] = empresaComConectus(SituacaoDaAtivacao::Antiga);
        Http::fake([API_DO_CONECTUS.'empresas/loja-alfa/integracoes' => Http::response(['empresa' => ['nome' => 'Empresa Alfa'], 'retornoDoGoogle' => 'http://conectus.test/google/retorno', 'integracoes' => []])]);

        $this->actingAs(suporte())->get("/empresas/{$empresa->id}/sistemas/{$contratacao->id}/painel?aba=integracoes")
            ->assertInertia(fn (Assert $p) => $p->component('conectus/Empresa')->where('aba', 'integracoes')->where('dados.integracoes', []));
    });

    it('sends the logo in the signed body and records it on the company', function () {
        [$empresa, $contratacao] = empresaComConectus();
        Http::fake([API_DO_CONECTUS.'empresas/loja-alfa/dados' => Http::response(['mensagem' => 'Dados do Conectus salvos.'])]);

        $this->actingAs(administrador())->post("/empresas/{$empresa->id}/sistemas/{$contratacao->id}/painel/dados", [
            'fuso' => 'America/Sao_Paulo', 'cor_primaria' => '#112233', 'cor_secundaria' => '#445566', 'limite_de_numeros' => 2,
            'logo' => UploadedFile::fake()->image('logo.png', 10, 10),
        ])->assertSessionHas('toast.type', 'success');

        Http::assertSent(fn (PedidoHttp $r) => $r->method() === 'PUT' && $r['logo']['nome'] === 'logo.png' && base64_decode($r['logo']['conteudo'], true) !== false);
        expect(Registro::query()->where('acao', 'conectus.empresa_dados')->sole()->alvo_id)->toBe($empresa->id);
    });

    it('keeps the integration secrets out of the records', function () {
        [$empresa, $contratacao] = empresaComConectus();
        Http::fake([API_DO_CONECTUS.'empresas/loja-alfa/integracoes/ia' => Http::response(['mensagem' => 'Inteligência artificial: salvo.'])]);

        $this->actingAs(administrador())->put("/empresas/{$empresa->id}/sistemas/{$contratacao->id}/painel/integracoes/ia", [
            'ativa' => true, 'credenciais' => ['provedor' => 'openai', 'chave' => 'sk-de-teste'],
        ])->assertSessionHas('toast.type', 'success');

        Http::assertSent(fn (PedidoHttp $r) => $r['credenciais']['chave'] === 'sk-de-teste');
        expect(json_encode(Registro::query()->get()->toArray()))->not->toContain('sk-de-teste');
    });
});
