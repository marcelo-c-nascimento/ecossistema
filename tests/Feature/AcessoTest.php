<?php

use App\Enums\PapelDoUsuario;
use App\Models\Registro;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

it('sends guests to the login screen', function () {
    $this->get('/')->assertRedirect('/login');
    $this->get('/empresas')->assertRedirect('/login');
});

it('requires two-factor verification before any screen except the account', function () {
    $usuario = Usuario::factory()->create(['papel' => PapelDoUsuario::Administrador]);

    $this->actingAs($usuario)->get('/empresas')->assertRedirect('/conta/seguranca');
    $this->actingAs($usuario)->get('/conta/seguranca')->assertOk();
});

it('logs in an active user and records it', function () {
    $usuario = Usuario::factory()->create(['email' => 'pessoa@markcel.test', 'password' => 'senha-forte-123']);

    $this->post('/login', ['email' => 'pessoa@markcel.test', 'password' => 'senha-forte-123'])->assertRedirect('/');

    $this->assertAuthenticatedAs($usuario);
    expect(Registro::query()->where('acao', 'acesso.entrou')->where('usuario_id', $usuario->id)->exists())->toBeTrue()
        ->and($usuario->fresh()->ultimo_acesso_em)->not->toBeNull();
});

it('refuses the login of a deactivated user and records the refusal', function () {
    Usuario::factory()->create(['email' => 'fora@markcel.test', 'password' => 'senha-forte-123', 'ativo' => false]);

    $this->post('/login', ['email' => 'fora@markcel.test', 'password' => 'senha-forte-123'])->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(Registro::query()->where('acao', 'acesso.recusado')->exists())->toBeTrue();
});

it('logs out a user deactivated while the session is open', function () {
    $usuario = administrador(['ativo' => false]);

    $this->actingAs($usuario)->get('/')->assertRedirect('/login');
    $this->assertGuest();
});

it('lets the support role look but not change anything', function () {
    $suporte = suporte();

    $this->actingAs($suporte)->get('/empresas')->assertOk();
    $this->actingAs($suporte)->get('/sistemas')->assertOk();
    $this->actingAs($suporte)->get('/tipos-de-empresa')->assertOk();
    $this->actingAs($suporte)->get('/registros')->assertOk();

    $this->actingAs($suporte)->get('/usuarios')->assertForbidden();
    $this->actingAs($suporte)->get('/empresas/nova')->assertForbidden();
    $this->actingAs($suporte)->post('/sistemas', ['nome' => 'X', 'codigo' => 'x', 'e_sistema' => true, 'e_subsistema' => false, 'e_servico' => false])->assertForbidden();
    $this->actingAs($suporte)->post('/tipos-de-empresa', ['nome' => 'X', 'codigo' => 'x'])->assertForbidden();
});

it('shares the user and the services menu with the screens', function () {
    $this->actingAs(administrador(['nome' => 'Pessoa Admin']))->get('/')
        ->assertInertia(fn ($pagina) => $pagina
            ->component('Inicio')
            ->where('auth.usuario.nome', 'Pessoa Admin')
            ->where('auth.usuario.administrador', true)
            ->where('servicos', fn ($servicos) => collect($servicos)->pluck('nome')->sort()->values()->all() === ['Enfeites', 'Suporte']));
});

it('never lets a record be changed or deleted, not even straight in the database', function () {
    $registro = Registro::query()->create(['quem' => 'Teste', 'acao' => 'teste', 'descricao' => 'Algo']);

    expect(fn () => $registro->update(['descricao' => 'Outra']))->toThrow(LogicException::class)
        ->and(fn () => $registro->delete())->toThrow(LogicException::class)
        ->and(fn () => DB::table('registros')->where('id', $registro->id)->update(['descricao' => 'Outra']))->toThrow(Exception::class)
        ->and(fn () => DB::table('registros')->where('id', $registro->id)->delete())->toThrow(Exception::class);
});

it('creates the first user from the command with a hidden password', function () {
    $this->artisan('ecossistema:usuario', ['email' => 'Primeira@MarkCel.test', '--nome' => 'Primeira Pessoa'])
        ->expectsQuestion('Senha (não aparece na tela)', 'senha-forte-123')
        ->expectsQuestion('Repita a senha', 'senha-forte-123')
        ->assertSuccessful();

    $usuario = Usuario::query()->where('email', 'primeira@markcel.test')->firstOrFail();

    expect($usuario->papel)->toBe(PapelDoUsuario::Administrador)
        ->and($usuario->temDoisFatores())->toBeFalse()
        ->and(Registro::query()->where('acao', 'usuario.criado')->exists())->toBeTrue();
});

it('refuses the command when the passwords differ', function () {
    $this->artisan('ecossistema:usuario', ['email' => 'outra@markcel.test', '--nome' => 'Outra'])
        ->expectsQuestion('Senha (não aparece na tela)', 'senha-forte-123')
        ->expectsQuestion('Repita a senha', 'senha-diferente-1')
        ->assertFailed();

    expect(Usuario::query()->where('email', 'outra@markcel.test')->exists())->toBeFalse();
});

it('resets password and two-factor verification from the emergency command', function () {
    $usuario = administrador(['email' => 'perdeu@markcel.test']);

    $this->artisan('ecossistema:redefinir-acesso', ['email' => 'perdeu@markcel.test'])
        ->expectsQuestion('Nova senha (não aparece na tela)', 'senha-nova-12345')
        ->expectsQuestion('Repita a senha', 'senha-nova-12345')
        ->assertSuccessful();

    expect($usuario->fresh()->temDoisFatores())->toBeFalse();
});
