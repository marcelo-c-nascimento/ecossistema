<?php

use App\Models\AreaDeAtuacao;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\ItemConfiguravel;
use App\Models\Registro;
use App\Models\Sistema;
use App\Models\TipoDeEmpresa;
use App\Support\Configuracao\Configuracao;

/** Um sistema novo com um item termo (padrão neutro) e um item que a empresa não ajusta. */
function cenarioDeConfiguracao(): object
{
    $sistema = Sistema::query()->create(['codigo' => 'sistema-teste', 'nome' => 'Sistema Teste', 'e_sistema' => true]);
    $termo = $sistema->itens()->create(['chave' => 'termo_pessoa', 'rotulo' => 'Pessoa', 'especie' => 'termo', 'padrao' => ['singular' => 'pessoa', 'plural' => 'pessoas'], 'empresa_ajusta' => true]);
    $fixo = $sistema->itens()->create(['chave' => 'regra', 'rotulo' => 'Regra', 'especie' => 'liga_desliga', 'padrao' => false, 'empresa_ajusta' => false]);
    $tipo = TipoDeEmpresa::query()->create(['codigo' => 'tipo-a', 'nome' => 'Tipo A']);
    $area1 = $tipo->areas()->create(['nome' => 'Área 1']);
    $area2 = $tipo->areas()->create(['nome' => 'Área 2']);
    $empresa = Empresa::factory()->create(['tipo_de_empresa_id' => $tipo->id]);
    Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => $sistema->id, 'ligado' => true]);

    return (object) compact('sistema', 'termo', 'fixo', 'tipo', 'area1', 'area2', 'empresa');
}

function valeNaEmpresa(Empresa $empresa, string $chave): mixed
{
    return Configuracao::valoresDaEmpresa($empresa)['sistema-teste'][$chave];
}

it('registers, edits and deletes company types, but not one in use', function () {
    $admin = administrador();

    $this->actingAs($admin)->post('/tipos-de-empresa', ['nome' => 'Escola', 'codigo' => 'escola', 'descricao' => 'Teste'])->assertRedirect();
    $tipo = TipoDeEmpresa::query()->where('codigo', 'escola')->firstOrFail();

    $this->actingAs($admin)->put("/tipos-de-empresa/{$tipo->id}", ['nome' => 'Escola de idiomas', 'codigo' => 'escola'])->assertSessionHasNoErrors();
    expect($tipo->fresh()->nome)->toBe('Escola de idiomas');

    $empresa = Empresa::factory()->create(['tipo_de_empresa_id' => $tipo->id]);
    $this->actingAs($admin)->delete("/tipos-de-empresa/{$tipo->id}")->assertSessionHasErrors('tipo');

    $empresa->delete();
    $this->actingAs($admin)->delete("/tipos-de-empresa/{$tipo->id}")->assertRedirect('/tipos-de-empresa');
    expect(TipoDeEmpresa::query()->whereKey($tipo->id)->exists())->toBeFalse()
        ->and(Registro::query()->whereIn('acao', ['tipo.criado', 'tipo.alterado', 'tipo.excluido'])->count())->toBe(3);
});

it('registers areas of activity per type and blocks deleting one a company chose', function () {
    $admin = administrador();
    $c = cenarioDeConfiguracao();

    $this->actingAs($admin)->post("/tipos-de-empresa/{$c->tipo->id}/areas", ['nome' => 'Área 3'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post("/tipos-de-empresa/{$c->tipo->id}/areas", ['nome' => 'Área 3'])->assertSessionHasErrors('nome');

    $c->empresa->areas()->attach($c->area1->id, ['principal' => true]);
    $this->actingAs($admin)->delete("/tipos-de-empresa/{$c->tipo->id}/areas/{$c->area1->id}")->assertSessionHasErrors('area');

    // Área de outro tipo pelo endereço deste: não existe.
    $outro = TipoDeEmpresa::query()->create(['codigo' => 'outro', 'nome' => 'Outro']);
    $this->actingAs($admin)->get("/tipos-de-empresa/{$outro->id}/areas/{$c->area1->id}")->assertNotFound();
});

it('resolves each item from company to main area to other areas to type to the item default', function () {
    $admin = administrador();
    $c = cenarioDeConfiguracao();
    $c->empresa->areas()->attach([$c->area1->id => ['principal' => false], $c->area2->id => ['principal' => true]]);

    expect(valeNaEmpresa($c->empresa, 'termo_pessoa'))->toEqual(['singular' => 'pessoa', 'plural' => 'pessoas']);

    $this->actingAs($admin)->put("/tipos-de-empresa/{$c->tipo->id}/configuracao/{$c->termo->id}", ['valor' => ['singular' => 'cliente', 'plural' => 'clientes']])->assertSessionHasNoErrors();
    expect(valeNaEmpresa($c->empresa, 'termo_pessoa'))->toEqual(['singular' => 'cliente', 'plural' => 'clientes']);

    $this->actingAs($admin)->put("/tipos-de-empresa/{$c->tipo->id}/areas/{$c->area1->id}/configuracao/{$c->termo->id}", ['valor' => ['singular' => 'aluno', 'plural' => 'alunos']])->assertSessionHasNoErrors();
    expect(valeNaEmpresa($c->empresa, 'termo_pessoa'))->toEqual(['singular' => 'aluno', 'plural' => 'alunos']);

    $this->actingAs($admin)->put("/tipos-de-empresa/{$c->tipo->id}/areas/{$c->area2->id}/configuracao/{$c->termo->id}", ['valor' => ['singular' => 'membro', 'plural' => 'membros']])->assertSessionHasNoErrors();
    expect(valeNaEmpresa($c->empresa, 'termo_pessoa'))->toEqual(['singular' => 'membro', 'plural' => 'membros']);

    $this->actingAs($admin)->put("/empresas/{$c->empresa->id}/configuracao/{$c->termo->id}", ['valor' => ['singular' => 'sócio', 'plural' => 'sócios']])->assertSessionHasNoErrors();
    expect(valeNaEmpresa($c->empresa, 'termo_pessoa'))->toEqual(['singular' => 'sócio', 'plural' => 'sócios']);

    // Limpar volta a herdar, nível a nível.
    $this->actingAs($admin)->delete("/empresas/{$c->empresa->id}/configuracao/{$c->termo->id}");
    expect(valeNaEmpresa($c->empresa, 'termo_pessoa'))->toEqual(['singular' => 'membro', 'plural' => 'membros']);

    $tela = collect(Configuracao::daEmpresa($c->empresa))->firstWhere('sistema.codigo', 'sistema-teste')['itens'];
    $item = collect($tela)->firstWhere('chave', 'termo_pessoa');
    expect($item['origem'])->toBe('area')->and($item['origemNome'])->toBe('Área 2')->and($item['temProprio'])->toBeFalse();

    expect(Registro::query()->where('acao', 'configuracao.salva')->count())->toBe(4)
        ->and(Registro::query()->where('acao', 'configuracao.limpa')->count())->toBe(1);
});

it('only lets the company adjust items marked as adjustable', function () {
    $admin = administrador();
    $c = cenarioDeConfiguracao();

    $this->actingAs($admin)->put("/empresas/{$c->empresa->id}/configuracao/{$c->fixo->id}", ['valor' => true])->assertSessionHasErrors('valor');
    expect(valeNaEmpresa($c->empresa, 'regra'))->toBeFalse();

    $tela = collect(Configuracao::daEmpresa($c->empresa))->firstWhere('sistema.codigo', 'sistema-teste')['itens'];
    expect(collect($tela)->firstWhere('chave', 'regra')['editavel'])->toBeFalse()
        ->and(collect($tela)->firstWhere('chave', 'termo_pessoa')['editavel'])->toBeTrue();
});

it('validates the value by the kind of item', function () {
    $admin = administrador();
    $c = cenarioDeConfiguracao();

    $this->actingAs($admin)->put("/tipos-de-empresa/{$c->tipo->id}/configuracao/{$c->termo->id}", ['valor' => ['singular' => 'só um']])->assertSessionHasErrors('valor');
    $this->actingAs($admin)->put("/tipos-de-empresa/{$c->tipo->id}/configuracao/{$c->fixo->id}", ['valor' => 'talvez'])->assertSessionHasErrors('valor');
    $this->actingAs($admin)->put("/tipos-de-empresa/{$c->tipo->id}/configuracao/{$c->fixo->id}", ['valor' => false])->assertSessionHasNoErrors();
    expect(valeNaEmpresa($c->empresa, 'regra'))->toBeFalse();
});

it('shows on the company screen only the systems it has switched on', function () {
    $c = cenarioDeConfiguracao();
    $sem = Empresa::factory()->create(['tipo_de_empresa_id' => $c->tipo->id]);

    expect(collect(Configuracao::daEmpresa($c->empresa))->pluck('sistema.codigo')->all())->toContain('sistema-teste')
        ->and(Configuracao::daEmpresa($sem))->toBe([]);
});

it('fills the loaded clinic type and lets an area override the vocabulary', function () {
    $clinica = TipoDeEmpresa::query()->where('codigo', 'clinica')->firstOrFail();
    $area = AreaDeAtuacao::query()->where('tipo_de_empresa_id', $clinica->id)
        ->whereHas('valores', fn ($q) => $q->whereHas('item', fn ($i) => $i->where('chave', 'termo_atendido')))->firstOrFail();
    $empresa = Empresa::factory()->create(['tipo_de_empresa_id' => $clinica->id]);

    $doTipo = Configuracao::valoresDaEmpresa($empresa)['encorpus']['termo_atendido'];
    $empresa->areas()->attach($area->id, ['principal' => true]);
    $daArea = Configuracao::valoresDaEmpresa($empresa)['encorpus']['termo_atendido'];

    expect($daArea)->not->toBe($doTipo)
        ->and(ItemConfiguravel::query()->where('chave', 'termo_atendido')->value('padrao'))->not->toBe($doTipo);
});

it('renders the type and area screens with the configuration', function () {
    $admin = administrador();
    $c = cenarioDeConfiguracao();

    $this->actingAs($admin)->get('/tipos-de-empresa')->assertInertia(fn ($p) => $p->component('tipos/Index'));
    $this->actingAs($admin)->get("/tipos-de-empresa/{$c->tipo->id}")->assertInertia(fn ($p) => $p->component('tipos/Show')->has('areas', 2));
    $this->actingAs($admin)->get("/tipos-de-empresa/{$c->tipo->id}/areas/{$c->area1->id}")->assertInertia(fn ($p) => $p->component('tipos/Area')->where('area.nome', 'Área 1'));
});
