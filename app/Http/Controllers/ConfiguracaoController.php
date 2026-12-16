<?php

namespace App\Http\Controllers;

use App\Models\AreaDeAtuacao;
use App\Models\Empresa;
use App\Models\ItemConfiguravel;
use App\Models\TipoDeEmpresa;
use App\Models\ValorConfigurado;
use App\Support\Configuracao\ValorDoItem;
use App\Support\Registros\Registros;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Grava ou limpa o valor de um item configurável num dos três níveis: o tipo PREENCHE, a área
 * SOBREPÕE e a empresa AJUSTA (só os itens marcados como ajustáveis). Limpar volta a herdar.
 */
class ConfiguracaoController extends Controller
{
    public function salvarDoTipo(Request $request, TipoDeEmpresa $tipo, ItemConfiguravel $item): RedirectResponse
    {
        return $this->salvar($request, $item, ['tipo_de_empresa_id' => $tipo->id], "no tipo {$tipo->nome}", $tipo);
    }

    public function limparDoTipo(TipoDeEmpresa $tipo, ItemConfiguravel $item): RedirectResponse
    {
        return $this->limpar($item, ['tipo_de_empresa_id' => $tipo->id], "no tipo {$tipo->nome}", $tipo);
    }

    public function salvarDaArea(Request $request, TipoDeEmpresa $tipo, AreaDeAtuacao $area, ItemConfiguravel $item): RedirectResponse
    {
        abort_unless($area->tipo_de_empresa_id === $tipo->id, 404);

        return $this->salvar($request, $item, ['area_de_atuacao_id' => $area->id], "na área {$area->nome} ({$tipo->nome})", $area);
    }

    public function limparDaArea(TipoDeEmpresa $tipo, AreaDeAtuacao $area, ItemConfiguravel $item): RedirectResponse
    {
        abort_unless($area->tipo_de_empresa_id === $tipo->id, 404);

        return $this->limpar($item, ['area_de_atuacao_id' => $area->id], "na área {$area->nome} ({$tipo->nome})", $area);
    }

    public function salvarDaEmpresa(Request $request, Empresa $empresa, ItemConfiguravel $item): RedirectResponse
    {
        $this->soAjustavel($item);

        return $this->salvar($request, $item, ['empresa_id' => $empresa->id], "na empresa {$empresa->nome}", $empresa);
    }

    public function limparDaEmpresa(Empresa $empresa, ItemConfiguravel $item): RedirectResponse
    {
        return $this->limpar($item, ['empresa_id' => $empresa->id], "na empresa {$empresa->nome}", $empresa);
    }

    /**
     * @param  array<string, int>  $dono
     */
    private function salvar(Request $request, ItemConfiguravel $item, array $dono, string $onde, Model $alvo): RedirectResponse
    {
        $valor = ValorDoItem::normalizar($item->especie, $request->input('valor'));

        ValorConfigurado::query()->updateOrCreate(
            ['item_configuravel_id' => $item->id, 'tipo_de_empresa_id' => null, 'area_de_atuacao_id' => null, 'empresa_id' => null, ...$dono],
            ['valor' => $valor],
        );

        $item->loadMissing('sistema:id,nome');
        Registros::registrar('configuracao.salva', "Preencheu «{$item->rotulo}» ({$item->sistema->nome}) {$onde}.", $alvo, ['item' => $item->chave, 'sistema' => $item->sistema->nome]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Salvo.']);
    }

    /**
     * @param  array<string, int>  $dono
     */
    private function limpar(ItemConfiguravel $item, array $dono, string $onde, Model $alvo): RedirectResponse
    {
        ValorConfigurado::query()->where('item_configuravel_id', $item->id)->where($dono)->delete();

        $item->loadMissing('sistema:id,nome');
        Registros::registrar('configuracao.limpa', "Limpou «{$item->rotulo}» ({$item->sistema->nome}) {$onde}: volta a herdar.", $alvo, ['item' => $item->chave, 'sistema' => $item->sistema->nome]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Limpo: volta a valer o de cima.']);
    }

    private function soAjustavel(ItemConfiguravel $item): void
    {
        if (! $item->empresa_ajusta) {
            throw ValidationException::withMessages(['valor' => 'Este item não pode ser ajustado por empresa: ele vale para o tipo (e a área) inteiro.']);
        }
    }
}
