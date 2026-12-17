<?php

use App\Enums\SituacaoDaAtivacao;
use App\Enums\SituacaoDaEmpresa;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\GrupoDeEmpresas;
use App\Models\Registro;
use App\Support\Cadastros\Identificador;

/** @return array<string, mixed> */
function dadosDaEmpresa(array $mais = []): array
{
    return [
        'nome' => 'Empresa Alfa', 'razao_social' => 'Empresa Alfa Ltda',
        'documento' => '00.000.000/0001-00', 'email' => 'contato@alfa.test', 'telefone' => '(41) 3333-4444',
        'cidade' => 'Cidade', 'uf' => 'pr', 'grupo' => 'Grupo Alfa',
        ...$mais,
    ];
}

it('registers a company with the next 4-digit code, a new group, and records it', function () {
    $admin = administrador();
    Empresa::factory()->create(['codigo' => '0007']);

    $this->actingAs($admin)->get('/empresas/nova')->assertInertia(fn ($p) => $p->component('empresas/Form')->where('proximoCodigo', '0008'));
    $this->actingAs($admin)->post('/empresas', dadosDaEmpresa(['codigo' => 'ignorado']))->assertRedirect();

    $empresa = Empresa::query()->where('nome', 'Empresa Alfa')->firstOrFail();
    expect($empresa->codigo)->toBe('0008')
        ->and($empresa->uf)->toBe('PR')
        ->and($empresa->grupo?->nome)->toBe('Grupo Alfa')
        ->and(Registro::query()->where('acao', 'empresa.criada')->where('alvo_id', $empresa->id)->exists())->toBeTrue();

    $this->actingAs($admin)->post('/empresas', dadosDaEmpresa(['nome' => 'Empresa Beta']))->assertRedirect();
    expect(Empresa::query()->where('nome', 'Empresa Beta')->value('codigo'))->toBe('0009');
});

it('never changes the code after the company is created', function () {
    $admin = administrador();
    $this->actingAs($admin)->post('/empresas', dadosDaEmpresa());
    $empresa = Empresa::query()->where('nome', 'Empresa Alfa')->firstOrFail();
    $codigo = $empresa->codigo;

    $this->actingAs($admin)->put("/empresas/{$empresa->id}", dadosDaEmpresa(['codigo' => '9999', 'nome' => 'Alfa Nova', 'grupo' => '']))->assertSessionHasNoErrors();

    expect($empresa->fresh()->codigo)->toBe($codigo)
        ->and($empresa->fresh()->nome)->toBe('Alfa Nova')
        ->and($empresa->fresh()->grupo_id)->toBeNull()
        ->and(GrupoDeEmpresas::query()->where('nome', 'Grupo Alfa')->exists())->toBeTrue();
});

it('suggests the identifier in each system from the company name, unique per system', function () {
    expect(Identificador::doNome('Clínica São José & Filhos'))->toBe('clinica-sao-jose-filhos')
        ->and(Identificador::doNome('123 Studio'))->toBe('empresa-123-studio')
        ->and(strlen(Identificador::doNome(str_repeat('Nome muito comprido ', 10))))->toBeLessThanOrEqual(40);

    $admin = administrador();
    $a = Empresa::factory()->create(['nome' => 'Espaço Vida']);
    $b = Empresa::factory()->create(['nome' => 'Espaco Vida']);
    $encorpus = sistemaDaCarga('encorpus');

    $this->actingAs($admin)->post("/empresas/{$a->id}/sistemas", ['sistema_id' => $encorpus->id])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post("/empresas/{$b->id}/sistemas", ['sistema_id' => $encorpus->id])->assertSessionHasNoErrors();

    expect(Contratacao::query()->where('empresa_id', $a->id)->value('identificador'))->toBe('espaco-vida')
        ->and(Contratacao::query()->where('empresa_id', $b->id)->value('identificador'))->toBe('espaco-vida-2');
});

it('edits the identifier and the demonstration only before the activation, with the Encorpus slug format', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create(['nome' => 'Empresa Gama']);
    $outra = Empresa::factory()->create();
    $encorpus = sistemaDaCarga('encorpus');
    $c = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => $encorpus->id, 'identificador' => 'gama', 'ligado' => true]);
    Contratacao::query()->create(['empresa_id' => $outra->id, 'sistema_id' => $encorpus->id, 'identificador' => 'ocupado', 'ligado' => true]);

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$c->id}", ['identificador' => 'Com Espaço'])->assertSessionHasErrors('identificador');
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$c->id}", ['identificador' => '1abc'])->assertSessionHasErrors('identificador');
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$c->id}", ['identificador' => 'ocupado'])->assertSessionHasErrors('identificador');
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$c->id}", ['identificador' => 'gama-centro', 'demonstracao' => true])->assertSessionHasNoErrors();

    expect($c->fresh()->identificador)->toBe('gama-centro')->and($c->fresh()->demonstracao)->toBeTrue();

    $c->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Ativada]);
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$c->id}", ['identificador' => 'outro', 'demonstracao' => false])->assertSessionHasErrors('identificador');
    expect($c->fresh()->identificador)->toBe('gama-centro')->and($c->fresh()->demonstracao)->toBeTrue();
});

it('contracts a system and switches subsystems and services inside it before the activation', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create(['nome' => 'Empresa Beta']);
    $encorpus = sistemaDaCarga('encorpus');
    $conectus = sistemaDaCarga('conectus');
    $suporte = sistemaDaCarga('suporte');

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas", ['sistema_id' => $encorpus->id])->assertSessionHasNoErrors();
    $principal = Contratacao::query()->where('empresa_id', $empresa->id)->whereNull('dentro_de_id')->firstOrFail();
    expect($principal->situacao_da_ativacao)->toBe(SituacaoDaAtivacao::NaoAtivada);

    // Só item marcado como Sistema é contratado sozinho; e não duas vezes.
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas", ['sistema_id' => $suporte->id])->assertSessionHasErrors('sistema_id');
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas", ['sistema_id' => $encorpus->id])->assertSessionHasErrors('sistema_id');

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$principal->id}/dentro/{$conectus->id}", ['ligado' => true])->assertSessionHasNoErrors();
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$principal->id}/dentro/{$suporte->id}", ['ligado' => true])->assertSessionHasNoErrors();
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$principal->id}/dentro/{$suporte->id}", ['ligado' => false])->assertSessionHasNoErrors();

    $doConectus = Contratacao::query()->where('dentro_de_id', $principal->id)->where('sistema_id', $conectus->id)->firstOrFail();
    expect($doConectus->ligado)->toBeTrue()
        ->and($doConectus->identificador)->toBe('empresa-beta')
        ->and(Contratacao::query()->where('dentro_de_id', $principal->id)->where('sistema_id', $suporte->id)->value('ligado'))->toBeFalse()
        ->and(Registro::query()->where('alvo_tipo', 'Empresa')->where('alvo_id', $empresa->id)->pluck('acao')->all())
        ->toContain('empresa.sistema_contratado', 'empresa.item_ligado', 'empresa.item_desligado');

    $this->actingAs($admin)->get("/sistemas/{$conectus->id}")
        ->assertInertia(fn ($p) => $p->where('empresas.0.nome', 'Empresa Beta')->where('empresas.0.como', 'Dentro de Encorpus')->where('empresas.0.identificador', 'empresa-beta'));

    $this->actingAs($admin)->get("/empresas/{$empresa->id}")
        ->assertInertia(fn ($p) => $p->component('empresas/Show')
            ->where('sistemas.0.sistema.nome', 'Encorpus')
            ->where('sistemas.0.identificador', 'empresa-beta')
            ->where('sistemas.0.situacao', 'nao_ativada')
            ->where('sistemas.0.dentro', fn ($dentro) => collect($dentro)->firstWhere('sistema.nome', 'Conectus')['contratacao']['ligado'] === true
                && collect($dentro)->firstWhere('sistema.nome', 'Conectus')['contratacao']['modulos'][0]['chave'] === 'catalogo'
                && collect($dentro)->firstWhere('sistema.nome', 'Enfeites')['tipo'] === 'servico'));
});

it('lets a service be switched on in any system and a subsystem only where it says', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();
    $conectus = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('conectus')->id, 'identificador' => 'loja-x', 'ligado' => true]);

    // O Enfeites é Serviço: liga em qualquer Sistema (inclusive o Conectus).
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$conectus->id}/dentro/".sistemaDaCarga('enfeites')->id, ['ligado' => true])
        ->assertSessionHasNoErrors();

    // O Encorpus não é Subsistema nem Serviço.
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$conectus->id}/dentro/".sistemaDaCarga('encorpus')->id, ['ligado' => true])
        ->assertSessionHasErrors('ligado');

    // Contratação de outra empresa pelo endereço desta: não existe.
    $outra = Empresa::factory()->create();
    $this->actingAs($admin)->put("/empresas/{$outra->id}/sistemas/{$conectus->id}/ligado", ['ligado' => false])->assertNotFound();
});

it('switches modules per company: all start on, off is stored', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();
    $c = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('conectus')->id, 'identificador' => 'loja-y', 'ligado' => true]);

    expect($c->fresh()->mapaDeModulos())->toBe(['catalogo' => true, 'vendas_do_erp' => true, 'clientes_vip' => true, 'metas_e_comissao' => true, 'cupons' => true, 'perguntas_de_fechamento' => true]);

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$c->id}/modulos/cupons", ['ligado' => false])->assertSessionHasNoErrors();
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$c->id}/modulos/inexistente", ['ligado' => false])->assertNotFound();

    expect($c->fresh()->modulos)->toBe(['cupons' => false])
        ->and($c->fresh()->mapaDeModulos()['cupons'])->toBeFalse()
        ->and(Registro::query()->where('acao', 'empresa.modulo_desligado')->exists())->toBeTrue();

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$c->id}/modulos/cupons", ['ligado' => true]);
    expect($c->fresh()->modulos)->toBe([]);
});

it('removes a contracted system that was not activated, but not an activated one', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();
    $principal = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('encorpus')->id, 'ligado' => true]);
    Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistemaDaCarga('conectus')->id, 'dentro_de_id' => $principal->id, 'ligado' => true]);

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$principal->id}/ligado", ['ligado' => false])->assertSessionHasNoErrors();
    expect($principal->fresh()->ligado)->toBeFalse();

    $principal->update(['situacao_da_ativacao' => SituacaoDaAtivacao::Ativada]);
    $this->actingAs($admin)->delete("/empresas/{$empresa->id}/sistemas/{$principal->id}")->assertSessionHasErrors('ligado');

    $principal->update(['situacao_da_ativacao' => SituacaoDaAtivacao::NaoAtivada]);
    $this->actingAs($admin)->delete("/empresas/{$empresa->id}/sistemas/{$principal->id}")->assertSessionHasNoErrors();
    expect(Contratacao::query()->where('empresa_id', $empresa->id)->count())->toBe(0);
});

it('suspends and reactivates a company with the reason, without systems to tell', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/suspender", [])->assertSessionHasErrors('motivo');
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/suspender", ['motivo' => 'Pedido da empresa'])->assertSessionHasNoErrors();
    expect($empresa->fresh()->situacao)->toBe(SituacaoDaEmpresa::Suspensa)->and($empresa->fresh()->motivo_da_suspensao)->toBe('Pedido da empresa');

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/reativar")->assertSessionHasNoErrors();
    expect($empresa->fresh()->situacao)->toBe(SituacaoDaEmpresa::Ativa);
});

it('deletes a company without activated systems at once, after the confirmation, but keeps its records', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/reativar");

    $this->actingAs($admin)->delete("/empresas/{$empresa->id}")->assertMethodNotAllowed();
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/exclusao", ['palavra' => 'EXCLUIR', 'codigo' => $empresa->codigo])->assertRedirect('/empresas');
    $this->actingAs($admin)->get("/empresas/{$empresa->id}")->assertRedirect('/empresas');

    expect(Empresa::query()->whereKey($empresa->id)->exists())->toBeFalse()
        ->and(Registro::query()->where('acao', 'empresa.reativada')->exists())->toBeTrue()
        ->and(Registro::query()->where('acao', 'empresa.excluida')->exists())->toBeTrue();
});

it('renders the overview, lists and forms', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();

    $this->actingAs($admin)->get('/')->assertInertia(fn ($p) => $p->component('Inicio')->has('sistemas', 4)->has('registros')->missing('totais.divergencias'));
    $this->actingAs($admin)->get('/empresas')->assertInertia(fn ($p) => $p->component('empresas/Index')->has('empresas', 1));
    $this->actingAs($admin)->get("/empresas/{$empresa->id}?aba=dados")->assertInertia(fn ($p) => $p->where('aba', 'dados')->missing('tipos'));
    $this->actingAs($admin)->get('/sistemas')->assertInertia(fn ($p) => $p->component('sistemas/Index')->has('sistemas', 4));
    $this->actingAs($admin)->get('/sistemas/novo')->assertInertia(fn ($p) => $p->component('sistemas/Form'));
    $this->actingAs($admin)->get('/importacao')->assertNotFound();
    $this->actingAs($admin)->get('/registros?busca=nada')->assertInertia(fn ($p) => $p->component('Registros'));
    $this->actingAs($admin)->get('/usuarios/novo')->assertInertia(fn ($p) => $p->component('usuarios/Form'));
    $this->actingAs($admin)->get('/conta/perfil')->assertInertia(fn ($p) => $p->component('conta/Perfil'));
    $this->actingAs($admin)->get('/tipos-de-empresa')->assertNotFound();
});

it('never reuses the code of a deleted company', function () {
    $primeira = Empresa::criarComCodigo(['nome' => 'Empresa Um', 'situacao' => SituacaoDaEmpresa::Ativa]);
    $segunda = Empresa::criarComCodigo(['nome' => 'Empresa Dois', 'situacao' => SituacaoDaEmpresa::Ativa]);
    $codigo = (int) $segunda->codigo;

    $segunda->delete();

    $terceira = Empresa::criarComCodigo(['nome' => 'Empresa Três', 'situacao' => SituacaoDaEmpresa::Ativa]);
    expect((int) $terceira->codigo)->toBe($codigo + 1)
        ->and((int) $primeira->codigo)->toBe($codigo - 1)
        ->and(Empresa::proximoCodigo())->toBe(str_pad((string) ($codigo + 2), 4, '0', STR_PAD_LEFT));
});
