<?php

namespace App\Http\Controllers;

use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\Sistema;
use App\Support\Registros\Registros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * O que a empresa tem: os sistemas contratados e, dentro de cada um, os subsistemas e serviços
 * ligados ou desligados. Nesta etapa só registra a escolha: a ligação automática nos sistemas
 * (criar a empresa no Conectus, as chaves, os endereços) é a Etapa 2.
 */
class ContratacoesController extends Controller
{
    public function store(Request $request, Empresa $empresa): RedirectResponse
    {
        $dados = $request->validate([
            'sistema_id' => ['required', 'integer', Rule::exists('sistemas', 'id')->where('e_sistema', true)],
        ], ['sistema_id.exists' => 'Escolha um item marcado como Sistema.'], ['sistema_id' => 'sistema']);

        $sistema = Sistema::query()->whereKey($dados['sistema_id'])->firstOrFail();

        if (Contratacao::query()->where('empresa_id', $empresa->id)->where('sistema_id', $sistema->id)->whereNull('dentro_de_id')->exists()) {
            throw ValidationException::withMessages(['sistema_id' => "{$empresa->nome} já tem {$sistema->nome}."]);
        }

        $contratacao = Contratacao::query()->create(['empresa_id' => $empresa->id, 'sistema_id' => $sistema->id, 'ligado' => true, 'mudou_em' => now()]);
        Registros::registrar('empresa.sistema_contratado', "Marcou {$sistema->nome} como contratado por {$empresa->nome}.", $empresa, ['sistema' => $sistema->codigo, 'contratacao' => $contratacao->id]);

        return back()->with('toast', ['type' => 'success', 'message' => "{$sistema->nome} registrado. Ligue os subsistemas e serviços dele, se houver."]);
    }

    public function update(Request $request, Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        abort_unless($contratacao->empresa_id === $empresa->id && $contratacao->dentro_de_id === null, 404);
        $ligado = $request->validate(['ligado' => ['required', 'boolean']])['ligado'];

        $contratacao->update(['ligado' => $ligado, 'mudou_em' => now()]);
        $nome = $contratacao->sistema->nome;
        Registros::registrar($ligado ? 'empresa.sistema_ligado' : 'empresa.sistema_desligado', ($ligado ? 'Ligou' : 'Desligou')." {$nome} de {$empresa->nome}.", $empresa, ['sistema' => $contratacao->sistema->codigo]);

        return back()->with('toast', ['type' => 'success', 'message' => $ligado ? "{$nome} ligado." : "{$nome} desligado."]);
    }

    public function destroy(Empresa $empresa, Contratacao $contratacao): RedirectResponse
    {
        abort_unless($contratacao->empresa_id === $empresa->id && $contratacao->dentro_de_id === null, 404);
        $nome = $contratacao->sistema->nome;
        $codigo = $contratacao->sistema->codigo;
        $contratacao->delete();

        Registros::registrar('empresa.sistema_retirado', "Tirou {$nome} de {$empresa->nome} (com os subsistemas e serviços ligados dentro dele).", $empresa, ['sistema' => $codigo]);

        return back()->with('toast', ['type' => 'success', 'message' => "{$nome} retirado da empresa."]);
    }

    /** Liga ou desliga um subsistema ou serviço dentro de um sistema contratado. */
    public function ligarDentro(Request $request, Empresa $empresa, Contratacao $contratacao, Sistema $sistema): RedirectResponse
    {
        abort_unless($contratacao->empresa_id === $empresa->id && $contratacao->dentro_de_id === null, 404);
        $ligado = $request->validate(['ligado' => ['required', 'boolean']])['ligado'];

        $hospedeiro = $contratacao->sistema;

        if (! ($sistema->e_subsistema || $sistema->e_servico) || ! $sistema->ligaEm()->whereKey($hospedeiro->id)->exists()) {
            throw ValidationException::withMessages(['ligado' => "{$sistema->nome} não pode ser ligado dentro de {$hospedeiro->nome}."]);
        }

        Contratacao::query()->updateOrCreate(
            ['empresa_id' => $empresa->id, 'sistema_id' => $sistema->id, 'dentro_de_id' => $contratacao->id],
            ['ligado' => $ligado, 'mudou_em' => now()],
        );

        Registros::registrar($ligado ? 'empresa.item_ligado' : 'empresa.item_desligado', ($ligado ? 'Ligou' : 'Desligou')." {$sistema->nome} dentro de {$hospedeiro->nome} para {$empresa->nome}.", $empresa, ['sistema' => $sistema->codigo, 'dentro_de' => $hospedeiro->codigo]);

        return back()->with('toast', ['type' => 'success', 'message' => ($ligado ? 'Ligado' : 'Desligado').": {$sistema->nome} dentro de {$hospedeiro->nome} (só registrado; a ligação automática é a Etapa 2)."]);
    }
}
