<?php

namespace App\Http\Controllers;

use App\Enums\EspecieDoItem;
use App\Models\ItemConfiguravel;
use App\Models\Sistema;
use App\Models\ValorConfigurado;
use App\Support\Configuracao\ValorDoItem;
use App\Support\Registros\Registros;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Os itens configuráveis que um sistema, subsistema ou serviço DECLARA. Item novo aparece na hora
 * para os tipos, as áreas e as empresas preencherem, sem mexer em código.
 */
class ItensConfiguraveisController extends Controller
{
    public function store(Request $request, Sistema $sistema): RedirectResponse
    {
        $dados = $request->validate([
            'chave' => ['required', 'string', 'max:80', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('itens_configuraveis', 'chave')->where('sistema_id', $sistema->id)],
            'especie' => ['required', Rule::enum(EspecieDoItem::class)],
            ...$this->regras(),
        ], ['chave.regex' => 'Use letras minúsculas sem acento, números e sublinhado, começando por letra.']);

        $especie = EspecieDoItem::from($dados['especie']);

        $item = $sistema->itens()->create([
            ...$dados,
            'padrao' => ValorDoItem::normalizar($especie, $dados['padrao'] ?? ValorDoItem::vazio($especie), 'padrao'),
            'ordem' => (int) $sistema->itens()->max('ordem') + 10,
        ]);

        Registros::registrar('item.declarado', "Declarou o item «{$item->rotulo}» em {$sistema->nome}.", $item, ['chave' => $item->chave, 'especie' => $especie->value]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Item declarado. Ele já aparece para os tipos de empresa preencherem.']);
    }

    public function update(Request $request, Sistema $sistema, ItemConfiguravel $item): RedirectResponse
    {
        abort_unless($item->sistema_id === $sistema->id, 404);
        $dados = $request->validate([
            'especie' => ['required', Rule::enum(EspecieDoItem::class)],
            ...$this->regras(),
            'ordem' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $especie = EspecieDoItem::from($dados['especie']);

        if ($especie !== $item->especie && ValorConfigurado::query()->where('item_configuravel_id', $item->id)->exists()) {
            throw ValidationException::withMessages(['especie' => 'Este item já tem valores preenchidos: para trocar a espécie, limpe os valores ou declare outro item.']);
        }

        $item->update([
            ...$dados,
            'ordem' => $dados['ordem'] ?? $item->ordem,
            'padrao' => ValorDoItem::normalizar($especie, $dados['padrao'] ?? ValorDoItem::vazio($especie), 'padrao'),
        ]);

        Registros::registrar('item.alterado', "Alterou o item «{$item->rotulo}» de {$sistema->nome}.", $item, ['campos' => array_keys($item->getChanges())]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Item salvo.']);
    }

    public function destroy(Sistema $sistema, ItemConfiguravel $item): RedirectResponse
    {
        abort_unless($item->sistema_id === $sistema->id, 404);
        $valores = ValorConfigurado::query()->where('item_configuravel_id', $item->id)->count();
        $item->delete();

        Registros::registrar('item.excluido', "Excluiu o item «{$item->rotulo}» de {$sistema->nome} ({$valores} valor(es) preenchido(s) saíram junto).", null, ['chave' => $item->chave, 'sistema' => $sistema->codigo]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Item excluído.']);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function regras(): array
    {
        return [
            'rotulo' => ['required', 'string', 'max:160'],
            'grupo' => ['nullable', 'string', 'max:80'],
            'padrao' => ['nullable'],
            'ajuda' => ['nullable', 'string', 'max:1000'],
            'empresa_ajusta' => ['required', 'boolean'],
        ];
    }
}
