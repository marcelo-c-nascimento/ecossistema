<?php

namespace App\Http\Controllers;

use App\Enums\PapelDoUsuario;
use App\Models\Usuario;
use App\Notifications\LinkDaSenha;
use App\Support\Listas\ListaDaTela;
use App\Support\Registros\Registros;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Usuários: a equipe da MarkCel que entra no Ecossistema (só o papel Administrador vê e altera).
 * Quem é cadastrado recebe um convite por e-mail para criar a senha; a verificação em duas
 * etapas é configurada no primeiro acesso.
 */
class UsuariosController extends Controller
{
    public function index(Request $request): Response
    {
        $ordem = ListaDaTela::doPedido($request, [
            'nome' => 'lower(usuarios.nome)',
            'email' => 'lower(usuarios.email)',
            'papel' => 'usuarios.papel',
            'ativo' => 'usuarios.ativo',
            'acesso' => 'usuarios.ultimo_acesso_em',
        ]);

        return Inertia::render('usuarios/Index', [
            'usuarios' => $ordem->paginar(Usuario::query()->orderBy('nome'))->through(fn (Usuario $u) => [
                'id' => $u->id,
                'nome' => $u->nome,
                'email' => $u->email,
                'papel' => $u->papel->rotulo(),
                'ativo' => $u->ativo,
                'doisFatores' => $u->temDoisFatores(),
                'ultimoAcesso' => $u->ultimo_acesso_em?->toIso8601String(),
            ]),
            'lista' => $ordem->paraATela(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('usuarios/Form', ['usuario' => null, 'papeis' => self::papeis()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('usuarios', 'email')],
            'papel' => ['required', Rule::enum(PapelDoUsuario::class)],
        ]);

        // Uma senha aleatória que ninguém conhece: quem entra cria a dele pelo convite.
        $usuario = Usuario::query()->create([...$dados, 'email' => Str::lower($dados['email']), 'password' => Str::password(40)]);
        $this->enviarConvite($usuario);

        Registros::registrar('usuario.criado', "Cadastrou o usuário {$usuario->nome} ({$usuario->papel->rotulo()}) e enviou o convite.", $usuario, ['papel' => $usuario->papel->value]);

        return to_route('usuarios.edit', $usuario)->with('toast', ['type' => 'success', 'message' => 'Usuário cadastrado. O convite foi enviado por e-mail.']);
    }

    public function edit(Usuario $usuario): Response
    {
        return Inertia::render('usuarios/Form', [
            'usuario' => [
                ...$usuario->only(['id', 'nome', 'email', 'ativo']),
                'papel' => $usuario->papel->value,
                'doisFatores' => $usuario->temDoisFatores(),
                'ultimoAcesso' => $usuario->ultimo_acesso_em?->toIso8601String(),
                'criadoEm' => $usuario->created_at->toIso8601String(),
            ],
            'papeis' => self::papeis(),
        ]);
    }

    public function update(Request $request, Usuario $usuario): RedirectResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('usuarios', 'email')->ignore($usuario)],
            'papel' => ['required', Rule::enum(PapelDoUsuario::class)],
            'ativo' => ['required', 'boolean'],
        ]);

        $tiraAdministrador = $usuario->eAdministrador() && $usuario->ativo
            && ($dados['papel'] !== PapelDoUsuario::Administrador->value || ! $dados['ativo']);

        if ($tiraAdministrador && $request->user()?->is($usuario)) {
            throw ValidationException::withMessages(['papel' => 'Você não pode tirar o seu próprio papel de Administrador nem se desativar.']);
        }

        if ($tiraAdministrador && Usuario::query()->where('papel', PapelDoUsuario::Administrador)->where('ativo', true)->count() <= 1) {
            throw ValidationException::withMessages(['papel' => 'O Ecossistema precisa de pelo menos um Administrador ativo.']);
        }

        $usuario->update([...$dados, 'email' => Str::lower($dados['email'])]);

        Registros::registrar('usuario.alterado', "Alterou o usuário {$usuario->nome}.", $usuario, ['campos' => array_keys($usuario->getChanges())]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Usuário salvo.']);
    }

    public function convidar(Usuario $usuario): RedirectResponse
    {
        $this->enviarConvite($usuario);
        Registros::registrar('usuario.convite_reenviado', "Reenviou o convite (link da senha) para {$usuario->nome}.", $usuario);

        return back()->with('toast', ['type' => 'success', 'message' => 'Link para criar a senha enviado por e-mail.']);
    }

    public function redefinirDoisFatores(Request $request, Usuario $usuario): RedirectResponse
    {
        abort_if($request->user()?->is($usuario), 422, 'Use Minha conta para a sua própria verificação.');

        $usuario->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        Registros::registrar('usuario.dois_fatores_redefinido', "Apagou a verificação em duas etapas de {$usuario->nome} (configura de novo no próximo acesso).", $usuario);

        return back()->with('toast', ['type' => 'success', 'message' => 'Verificação em duas etapas apagada. A pessoa configura de novo no próximo acesso.']);
    }

    /**
     * Exclui o usuário (só o Administrador, pela rota). Ninguém exclui a si mesmo nem o último
     * Administrador ativo. Os registros dele ficam, com o nome (gravado em "quem"); as ativações,
     * exclusões e conferências feitas por ele ficam sem o vínculo (a chave fica nula).
     */
    public function destroy(Request $request, Usuario $usuario): RedirectResponse
    {
        if ($request->user()?->is($usuario)) {
            throw ValidationException::withMessages(['usuario' => 'Você não pode excluir a si mesmo.']);
        }

        if ($usuario->eAdministrador() && $usuario->ativo
            && Usuario::query()->where('papel', PapelDoUsuario::Administrador)->where('ativo', true)->count() <= 1) {
            throw ValidationException::withMessages(['usuario' => 'O Ecossistema precisa de pelo menos um Administrador ativo.']);
        }

        DB::transaction(function () use ($usuario): void {
            Registros::registrar('usuario.excluido', "Excluiu o usuário {$usuario->nome} ({$usuario->papel->rotulo()}). Os registros dele ficam, com o nome.", $usuario, ['nome' => $usuario->nome, 'papel' => $usuario->papel->value]);

            // A sessão aberta e o link da senha pendente deixam de valer.
            DB::table('sessions')->where('user_id', $usuario->id)->delete();
            DB::table('password_reset_tokens')->where('email', $usuario->email)->delete();
            $usuario->delete();
        });

        return to_route('usuarios.index')->with('toast', ['type' => 'success', 'message' => "Usuário {$usuario->nome} excluído. Os registros dele ficam."]);
    }

    private function enviarConvite(Usuario $usuario): void
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker('usuarios');
        $usuario->notify(new LinkDaSenha($broker->createToken($usuario), convite: true));
    }

    /**
     * @return list<array{valor: string, rotulo: string, descricao: string}>
     */
    private static function papeis(): array
    {
        return array_map(fn (PapelDoUsuario $p) => ['valor' => $p->value, 'rotulo' => $p->rotulo(), 'descricao' => $p->descricao()], PapelDoUsuario::cases());
    }
}
