<?php

use App\Enums\PapelDoUsuario;
use App\Models\Registro;
use App\Models\Usuario;
use App\Notifications\LinkDaSenha;
use Illuminate\Support\Facades\Notification;

it('registers a team member, sends the invitation and records it', function () {
    Notification::fake();
    $admin = administrador();

    $this->actingAs($admin)->post('/usuarios', ['nome' => 'Pessoa Nova', 'email' => 'Nova@MarkCel.test', 'papel' => 'suporte'])
        ->assertRedirect();

    $nova = Usuario::query()->where('email', 'nova@markcel.test')->firstOrFail();
    expect($nova->papel)->toBe(PapelDoUsuario::Suporte);
    Notification::assertSentTo($nova, LinkDaSenha::class, fn (LinkDaSenha $n) => $n->convite);
    expect(Registro::query()->where('acao', 'usuario.criado')->where('alvo_id', $nova->id)->exists())->toBeTrue();
});

it('keeps at least one active administrator', function () {
    $admin = administrador();
    $outro = suporte();

    // Ninguém tira o próprio papel de Administrador nem se desativa.
    $this->actingAs($admin)->put("/usuarios/{$admin->id}", ['nome' => $admin->nome, 'email' => $admin->email, 'papel' => 'suporte', 'ativo' => true])
        ->assertSessionHasErrors('papel');

    $this->actingAs($admin)->put("/usuarios/{$outro->id}", ['nome' => $outro->nome, 'email' => $outro->email, 'papel' => 'administrador', 'ativo' => true])
        ->assertSessionHasNoErrors();
    expect($outro->fresh()->eAdministrador())->toBeTrue();
});

it('clears the two-factor verification of another user and resends the password link', function () {
    Notification::fake();
    $admin = administrador();
    $outro = suporte();

    $this->actingAs($admin)->delete("/usuarios/{$outro->id}/dois-fatores")->assertRedirect();
    expect($outro->fresh()->temDoisFatores())->toBeFalse();

    $this->actingAs($admin)->post("/usuarios/{$outro->id}/convite")->assertRedirect();
    Notification::assertSentTo($outro, LinkDaSenha::class);
});

it('lists the team with sortable columns', function () {
    $admin = administrador(['nome' => 'Bruna']);
    suporte(['nome' => 'Ana']);

    $this->actingAs($admin)->get('/usuarios?ordenar=nome&sentido=asc')
        ->assertInertia(fn ($p) => $p->component('usuarios/Index')->where('usuarios.data.0.nome', 'Ana')->where('usuarios.data.1.nome', 'Bruna'));
});
