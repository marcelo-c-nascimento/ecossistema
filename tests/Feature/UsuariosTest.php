<?php

use App\Enums\PapelDoUsuario;
use App\Models\Registro;
use App\Models\Usuario;
use App\Notifications\LinkDaSenha;
use App\Support\Registros\Registros;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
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

it('deletes a user with a record, keeping the records of that user with the name', function () {
    $admin = administrador();
    $outro = suporte(['nome' => 'Pessoa Que Sai']);
    $registro = Registros::registrar('teste.feito', 'Fez algo.', null, [], $outro);

    $this->actingAs($admin)->delete("/usuarios/{$outro->id}")->assertRedirect('/usuarios')->assertSessionHasNoErrors();

    $registro = Registro::query()->findOrFail($registro->id);
    expect(Usuario::query()->whereKey($outro->id)->exists())->toBeFalse()
        ->and($registro->usuario_id)->toBeNull()
        ->and($registro->quem)->toBe('Pessoa Que Sai')
        ->and(Registro::query()->where('acao', 'usuario.excluido')->where('alvo_id', $outro->id)->where('usuario_id', $admin->id)->sole()->descricao)->toContain('Pessoa Que Sai');
});

it('never deletes oneself nor the last active administrator, and only an administrator deletes', function () {
    $admin = administrador();
    $outro = suporte();

    $this->actingAs($admin)->delete("/usuarios/{$admin->id}")->assertSessionHasErrors(['usuario' => 'Você não pode excluir a si mesmo.']);
    $this->actingAs($outro)->delete("/usuarios/{$admin->id}")->assertForbidden();

    // O Administrador desativado pode sair (o último ativo, não: quem pede é sempre um ativo).
    $desativado = administrador(['ativo' => false]);
    $this->actingAs($admin)->delete("/usuarios/{$desativado->id}")->assertSessionHasNoErrors();
    expect(Usuario::query()->whereKey($desativado->id)->exists())->toBeFalse()
        ->and(Usuario::query()->whereKey($admin->id)->exists())->toBeTrue();
});

it('keeps the records append-only for anything other than the deleted user', function () {
    $registro = Registros::registrar('teste.feito', 'Fez algo.', null, [], administrador());

    // Cada tentativa num ponto de salvamento próprio (o erro do PostgreSQL não derruba o teste).
    $tentar = fn (Closure $mudar) => fn () => DB::transaction(fn () => $mudar(DB::table('registros')->where('id', $registro->id)));

    // O usuário existe: tirar o vínculo à mão não vale; mudar o texto ou apagar, nunca.
    expect($tentar(fn ($q) => $q->update(['usuario_id' => null])))->toThrow(QueryException::class)
        ->and($tentar(fn ($q) => $q->update(['descricao' => 'Outra coisa.'])))->toThrow(QueryException::class)
        ->and($tentar(fn ($q) => $q->delete()))->toThrow(QueryException::class)
        ->and(Registro::query()->findOrFail($registro->id)->descricao)->toBe('Fez algo.');
});
