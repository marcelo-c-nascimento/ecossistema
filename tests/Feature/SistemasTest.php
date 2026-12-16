<?php

use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\ItemConfiguravel;
use App\Models\Registro;
use App\Models\Sistema;
use App\Models\TipoDeEmpresa;
use App\Models\ValorConfigurado;

function sistema(string $codigo): Sistema
{
    return Sistema::query()->where('codigo', $codigo)->firstOrFail();
}

it('registers a system with any combination of the three boxes and where it can be linked', function () {
    $admin = administrador();

    $this->actingAs($admin)->post('/sistemas', [
        'nome' => 'Agenda Online', 'codigo' => 'agenda-online', 'descricao' => 'Teste',
        'e_sistema' => true, 'e_subsistema' => true, 'e_servico' => true,
        'liga_em' => [sistema('encorpus')->id],
    ])->assertRedirect();

    $novo = sistema('agenda-online');
    expect($novo->papeis())->toBe(['Sistema', 'Subsistema', 'Serviço'])
        ->and($novo->ligaEm()->pluck('codigo')->all())->toBe(['encorpus'])
        ->and(Registro::query()->where('acao', 'sistema.criado')->where('alvo_id', $novo->id)->exists())->toBeTrue();

    // Marcado como Serviço: ganha uma entrada no grupo "Serviços" do menu.
    $this->actingAs($admin)->get('/')->assertInertia(fn ($p) => $p->where('servicos', fn ($s) => collect($s)->pluck('codigo')->contains('agenda-online')));
    $this->actingAs($admin)->get('/servicos/agenda-online')->assertOk()->assertInertia(fn ($p) => $p->component('servicos/Show')->where('servico.nome', 'Agenda Online'));
});

it('refuses a system without any box, or a subsystem without where to link', function () {
    $admin = administrador();

    $this->actingAs($admin)->post('/sistemas', ['nome' => 'Nada', 'codigo' => 'nada', 'e_sistema' => false, 'e_subsistema' => false, 'e_servico' => false])
        ->assertSessionHasErrors('e_sistema');
    $this->actingAs($admin)->post('/sistemas', ['nome' => 'Sub', 'codigo' => 'sub', 'e_sistema' => false, 'e_subsistema' => true, 'e_servico' => false, 'liga_em' => []])
        ->assertSessionHasErrors('liga_em');
    $this->actingAs($admin)->post('/sistemas', ['nome' => 'Dentro', 'codigo' => 'dentro', 'e_sistema' => false, 'e_subsistema' => true, 'e_servico' => false, 'liga_em' => [sistema('suporte')->id]])
        ->assertSessionHasErrors('liga_em.0');
    $this->actingAs($admin)->post('/sistemas', ['nome' => 'Código', 'codigo' => 'Com Espaço', 'e_sistema' => true, 'e_subsistema' => false, 'e_servico' => false])
        ->assertSessionHasErrors('codigo');
});

it('only shows the service pages for items marked as service', function () {
    $this->actingAs(administrador())->get('/servicos/suporte')->assertOk()
        ->assertInertia(fn ($p) => $p->where('servico.nome', 'Suporte'));
    $this->actingAs(administrador())->get('/servicos/encorpus')->assertNotFound();
});

it('keeps the code, edits the rest and lists the companies that have it', function () {
    $admin = administrador();
    $encorpus = sistema('encorpus');
    $empresa = Empresa::factory()->create(['nome' => 'Empresa Alfa']);
    Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => $encorpus->id, 'ligado' => true]);

    $this->actingAs($admin)->put("/sistemas/{$encorpus->id}", [
        'nome' => 'Encorpus', 'codigo' => 'outro', 'descricao' => 'Nova descrição',
        'e_sistema' => true, 'e_subsistema' => false, 'e_servico' => false, 'liga_em' => [],
    ])->assertSessionHasNoErrors();

    expect($encorpus->fresh()->codigo)->toBe('encorpus')->and($encorpus->fresh()->descricao)->toBe('Nova descrição');

    $this->actingAs($admin)->get("/sistemas/{$encorpus->id}")
        ->assertInertia(fn ($p) => $p->component('sistemas/Show')->where('empresas.0.nome', 'Empresa Alfa')->where('empresas.0.como', 'Contratado'));
});

it('does not remove a system, a role or a host that companies are using', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();
    $encorpus = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistema('encorpus')->id, 'ligado' => true]);
    Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => sistema('conectus')->id, 'dentro_de_id' => $encorpus->id, 'ligado' => true]);
    $conectus = sistema('conectus');

    $this->actingAs($admin)->delete("/sistemas/{$conectus->id}")->assertSessionHasErrors('sistema');
    $this->actingAs($admin)->put("/sistemas/{$conectus->id}", [
        'nome' => 'Conectus', 'e_sistema' => true, 'e_subsistema' => false, 'e_servico' => false, 'liga_em' => [],
    ])->assertSessionHasErrors('e_subsistema');

    expect(Sistema::query()->whereKey($conectus->id)->exists())->toBeTrue();
});

it('deletes a system nobody has, with its items', function () {
    $admin = administrador();
    $enfeites = sistema('enfeites');
    $enfeites->itens()->create(['chave' => 'teste', 'rotulo' => 'Teste', 'especie' => 'texto', 'padrao' => '']);

    $this->actingAs($admin)->delete("/sistemas/{$enfeites->id}")->assertRedirect('/sistemas');

    expect(Sistema::query()->whereKey($enfeites->id)->exists())->toBeFalse()
        ->and(ItemConfiguravel::query()->where('chave', 'teste')->exists())->toBeFalse();
});

it('makes a newly declared item appear for every type to fill, without code changes', function () {
    $admin = administrador();
    $enfeites = sistema('enfeites');
    $tipo = TipoDeEmpresa::query()->where('codigo', 'loja')->firstOrFail();

    $this->actingAs($admin)->post("/sistemas/{$enfeites->id}/itens", [
        'chave' => 'mostrar_confete', 'rotulo' => 'Mostrar confete', 'grupo' => 'Efeitos',
        'especie' => 'liga_desliga', 'padrao' => true, 'empresa_ajusta' => true,
    ])->assertSessionHasNoErrors();

    $item = ItemConfiguravel::query()->where('chave', 'mostrar_confete')->firstOrFail();
    expect($item->padrao)->toBeTrue();

    $this->actingAs($admin)->get("/tipos-de-empresa/{$tipo->id}")->assertInertia(fn ($p) => $p
        ->where('configuracao', fn ($blocos) => collect($blocos)->contains(fn ($b) => $b['sistema']['codigo'] === 'enfeites'
            && collect($b['itens'])->contains(fn ($i) => $i['chave'] === 'mostrar_confete' && $i['vale'] === true && $i['origem'] === 'padrao'))));
});

it('validates the default by kind and blocks changing the kind of an item already filled', function () {
    $admin = administrador();
    $enfeites = sistema('enfeites');

    $this->actingAs($admin)->post("/sistemas/{$enfeites->id}/itens", [
        'chave' => 'nome_da_data', 'rotulo' => 'Nome', 'especie' => 'termo', 'padrao' => ['singular' => 'data'], 'empresa_ajusta' => false,
    ])->assertSessionHasErrors('padrao');

    $this->actingAs($admin)->post("/sistemas/{$enfeites->id}/itens", [
        'chave' => 'frases', 'rotulo' => 'Frases', 'especie' => 'lista', 'padrao' => "uma\n\n duas ", 'empresa_ajusta' => false,
    ])->assertSessionHasNoErrors();
    $item = ItemConfiguravel::query()->where('chave', 'frases')->firstOrFail();
    expect($item->padrao)->toBe(['uma', 'duas']);

    ValorConfigurado::query()->create(['item_configuravel_id' => $item->id, 'tipo_de_empresa_id' => TipoDeEmpresa::query()->value('id'), 'valor' => ['x']]);

    $this->actingAs($admin)->put("/sistemas/{$enfeites->id}/itens/{$item->id}", [
        'rotulo' => 'Frases', 'especie' => 'texto', 'padrao' => '', 'empresa_ajusta' => false,
    ])->assertSessionHasErrors('especie');
});
