<?php

use App\Enums\SituacaoDaEmpresa;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\GrupoDeEmpresas;
use App\Models\Registro;
use App\Models\Sistema;
use App\Models\TipoDeEmpresa;

function codigoDe(string $codigo): Sistema
{
    return Sistema::query()->where('codigo', $codigo)->firstOrFail();
}

/** @return array<string, mixed> */
function dadosDaEmpresa(array $mais = []): array
{
    $tipo = TipoDeEmpresa::query()->where('codigo', 'clinica')->firstOrFail();

    return [
        'codigo' => 'empresa-alfa', 'nome' => 'Empresa Alfa', 'razao_social' => 'Empresa Alfa Ltda',
        'documento' => '00.000.000/0001-00', 'email' => 'contato@alfa.test', 'telefone' => '(41) 3333-4444',
        'cidade' => 'Cidade', 'uf' => 'pr', 'tipo_de_empresa_id' => $tipo->id,
        'areas' => $tipo->areas()->pluck('id')->take(2)->all(), 'grupo' => 'Grupo Alfa',
        ...$mais,
    ];
}

it('registers a company with code, type, areas and a new group, and records it', function () {
    $admin = administrador();

    $this->actingAs($admin)->post('/empresas', dadosDaEmpresa())->assertRedirect();

    $empresa = Empresa::query()->where('codigo', 'empresa-alfa')->firstOrFail();
    expect($empresa->uf)->toBe('PR')
        ->and($empresa->grupo?->nome)->toBe('Grupo Alfa')
        ->and($empresa->areas()->count())->toBe(2)
        ->and($empresa->areas()->wherePivot('principal', true)->count())->toBe(1)
        ->and(Registro::query()->where('acao', 'empresa.criada')->where('alvo_id', $empresa->id)->exists())->toBeTrue();
});

it('refuses a repeated code, an invalid code and areas of another type', function () {
    $admin = administrador();
    Empresa::factory()->create(['codigo' => 'empresa-alfa']);
    $loja = TipoDeEmpresa::query()->where('codigo', 'loja')->firstOrFail();

    $this->actingAs($admin)->post('/empresas', dadosDaEmpresa())->assertSessionHasErrors('codigo');
    $this->actingAs($admin)->post('/empresas', dadosDaEmpresa(['codigo' => 'Com Espaço']))->assertSessionHasErrors('codigo');
    $this->actingAs($admin)->post('/empresas', dadosDaEmpresa(['codigo' => 'outra', 'tipo_de_empresa_id' => $loja->id]))->assertSessionHasErrors('areas');
});

it('never changes the code after the company is created', function () {
    $admin = administrador();
    $this->actingAs($admin)->post('/empresas', dadosDaEmpresa());
    $empresa = Empresa::query()->where('codigo', 'empresa-alfa')->firstOrFail();

    $this->actingAs($admin)->put("/empresas/{$empresa->id}", dadosDaEmpresa(['codigo' => 'mudou', 'nome' => 'Alfa Nova', 'grupo' => '']))->assertSessionHasNoErrors();

    expect($empresa->fresh()->codigo)->toBe('empresa-alfa')
        ->and($empresa->fresh()->nome)->toBe('Alfa Nova')
        ->and($empresa->fresh()->grupo_id)->toBeNull()
        ->and(GrupoDeEmpresas::query()->where('nome', 'Grupo Alfa')->exists())->toBeTrue();
});

it('contracts a system and switches subsystems and services inside it, only recording the choice', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create(['nome' => 'Empresa Beta']);
    $encorpus = codigoDe('encorpus');
    $conectus = codigoDe('conectus');
    $suporte = codigoDe('suporte');

    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas", ['sistema_id' => $encorpus->id])->assertSessionHasNoErrors();
    $principal = Contratacao::query()->where('empresa_id', $empresa->id)->whereNull('dentro_de_id')->firstOrFail();

    // Só item marcado como Sistema é contratado sozinho; e não duas vezes.
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas", ['sistema_id' => $suporte->id])->assertSessionHasErrors('sistema_id');
    $this->actingAs($admin)->post("/empresas/{$empresa->id}/sistemas", ['sistema_id' => $encorpus->id])->assertSessionHasErrors('sistema_id');

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$principal->id}/dentro/{$conectus->id}", ['ligado' => true])->assertSessionHasNoErrors();
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$principal->id}/dentro/{$suporte->id}", ['ligado' => true])->assertSessionHasNoErrors();
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$principal->id}/dentro/{$suporte->id}", ['ligado' => false])->assertSessionHasNoErrors();

    expect(Contratacao::query()->where('dentro_de_id', $principal->id)->where('sistema_id', $conectus->id)->value('ligado'))->toBeTrue()
        ->and(Contratacao::query()->where('dentro_de_id', $principal->id)->where('sistema_id', $suporte->id)->value('ligado'))->toBeFalse()
        ->and(Registro::query()->where('alvo_tipo', 'Empresa')->where('alvo_id', $empresa->id)->pluck('acao')->all())
        ->toContain('empresa.sistema_contratado', 'empresa.item_ligado', 'empresa.item_desligado');

    // Visto pelo sistema: o Conectus mostra a empresa, "dentro de Encorpus".
    $this->actingAs($admin)->get("/sistemas/{$conectus->id}")
        ->assertInertia(fn ($p) => $p->where('empresas.0.nome', 'Empresa Beta')->where('empresas.0.como', 'Dentro de Encorpus'));

    // Visto pela empresa: o que ela tem, e o aviso de que a ligação automática é a Etapa 2.
    $this->actingAs($admin)->get("/empresas/{$empresa->id}")
        ->assertInertia(fn ($p) => $p->component('empresas/Show')
            ->where('sistemas.0.sistema.nome', 'Encorpus')
            ->where('sistemas.0.dentro', fn ($dentro) => collect($dentro)->firstWhere('nome', 'Conectus')['ligado'] === true));
});

it('refuses to switch on an item inside a system it cannot run in', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();
    $conectus = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => codigoDe('conectus')->id, 'ligado' => true]);

    // O Enfeites só pode ser ligado no Encorpus (carga inicial).
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$conectus->id}/dentro/".codigoDe('enfeites')->id, ['ligado' => true])
        ->assertSessionHasErrors('ligado');

    // Contratação de outra empresa pelo endereço desta: não existe.
    $outra = Empresa::factory()->create();
    $this->actingAs($admin)->put("/empresas/{$outra->id}/sistemas/{$conectus->id}", ['ligado' => false])->assertNotFound();
});

it('switches off and removes a contracted system with what runs inside it', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();
    $principal = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => codigoDe('encorpus')->id, 'ligado' => true]);
    Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => codigoDe('conectus')->id, 'dentro_de_id' => $principal->id, 'ligado' => true]);

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/sistemas/{$principal->id}", ['ligado' => false])->assertSessionHasNoErrors();
    expect($principal->fresh()->ligado)->toBeFalse();

    $this->actingAs($admin)->delete("/empresas/{$empresa->id}/sistemas/{$principal->id}")->assertSessionHasNoErrors();
    expect(Contratacao::query()->where('empresa_id', $empresa->id)->count())->toBe(0);
});

it('suspends and reactivates a company with the reason', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/suspender", [])->assertSessionHasErrors('motivo');
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/suspender", ['motivo' => 'Pedido da empresa'])->assertSessionHasNoErrors();
    expect($empresa->fresh()->situacao)->toBe(SituacaoDaEmpresa::Suspensa)->and($empresa->fresh()->motivo_da_suspensao)->toBe('Pedido da empresa');

    $this->actingAs($admin)->put("/empresas/{$empresa->id}/reativar")->assertSessionHasNoErrors();
    expect($empresa->fresh()->situacao)->toBe(SituacaoDaEmpresa::Ativa);
});

it('deletes a company but keeps its records', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();
    $this->actingAs($admin)->put("/empresas/{$empresa->id}/reativar");

    $this->actingAs($admin)->delete("/empresas/{$empresa->id}")->assertRedirect('/empresas');

    expect(Empresa::query()->whereKey($empresa->id)->exists())->toBeFalse()
        ->and(Registro::query()->where('acao', 'empresa.reativada')->exists())->toBeTrue()
        ->and(Registro::query()->where('acao', 'empresa.excluida')->exists())->toBeTrue();
});

it('renders the overview, lists and forms', function () {
    $admin = administrador();
    $empresa = Empresa::factory()->create();

    $this->actingAs($admin)->get('/')->assertInertia(fn ($p) => $p->component('Inicio')->has('sistemas', 4)->has('registros'));
    $this->actingAs($admin)->get('/empresas')->assertInertia(fn ($p) => $p->component('empresas/Index')->has('empresas', 1));
    $this->actingAs($admin)->get('/empresas/nova')->assertInertia(fn ($p) => $p->component('empresas/Form')->has('tipos', 4));
    $this->actingAs($admin)->get("/empresas/{$empresa->id}?aba=configuracao")->assertInertia(fn ($p) => $p->where('aba', 'configuracao'));
    $this->actingAs($admin)->get('/sistemas')->assertInertia(fn ($p) => $p->component('sistemas/Index')->has('sistemas', 4));
    $this->actingAs($admin)->get('/sistemas/novo')->assertInertia(fn ($p) => $p->component('sistemas/Form'));
    $this->actingAs($admin)->get('/registros?busca=nada')->assertInertia(fn ($p) => $p->component('Registros'));
    $this->actingAs($admin)->get('/usuarios/novo')->assertInertia(fn ($p) => $p->component('usuarios/Form'));
    $this->actingAs($admin)->get('/conta/perfil')->assertInertia(fn ($p) => $p->component('conta/Perfil'));
});
