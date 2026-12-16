<?php

namespace App\Support\Configuracao;

use App\Models\AreaDeAtuacao;
use App\Models\Contratacao;
use App\Models\Empresa;
use App\Models\ItemConfiguravel;
use App\Models\Sistema;
use App\Models\TipoDeEmpresa;
use App\Models\ValorConfigurado;
use Illuminate\Support\Collection;

/**
 * O mecanismo genérico de configuração em três níveis:
 *  (a) cada sistema, subsistema ou serviço DECLARA os itens dele (com o valor padrão);
 *  (b) o tipo de empresa PREENCHE os itens, e a área de atuação pode SOBREPOR;
 *  (c) a empresa pode AJUSTAR os itens marcados como ajustáveis.
 * O que vale, do mais específico ao mais geral: empresa › área principal › outras áreas
 * escolhidas (em ordem de nome) › tipo › padrão do item.
 */
class Configuracao
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function doTipo(TipoDeEmpresa $tipo): array
    {
        $camadas = [['tipo', null, self::valores('tipo_de_empresa_id', [$tipo->id])]];

        return self::montar(self::sistemasComItens(), $camadas, 'tipo', fn () => true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function daArea(AreaDeAtuacao $area): array
    {
        $camadas = [
            ['area', $area->nome, self::valores('area_de_atuacao_id', [$area->id])],
            ['tipo', null, self::valores('tipo_de_empresa_id', [$area->tipo_de_empresa_id])],
        ];

        return self::montar(self::sistemasComItens(), $camadas, 'area', fn () => true);
    }

    /**
     * Os itens dos sistemas, subsistemas e serviços que a empresa tem ligados.
     *
     * @return list<array<string, mixed>>
     */
    public static function daEmpresa(Empresa $empresa): array
    {
        $ids = Contratacao::query()->where('empresa_id', $empresa->id)->where('ligado', true)->pluck('sistema_id')->unique();

        return self::montar(
            self::sistemasComItens()->whereIn('id', $ids)->values(),
            self::camadasDaEmpresa($empresa),
            'empresa',
            fn (ItemConfiguravel $item) => $item->empresa_ajusta,
        );
    }

    /**
     * O que vale para a empresa, por código de sistema e chave do item (o que a Etapa 2 vai mandar
     * a cada sistema). Considera todos os sistemas que declaram itens, contratados ou não.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function valoresDaEmpresa(Empresa $empresa): array
    {
        $resultado = [];

        foreach (self::montar(self::sistemasComItens(), self::camadasDaEmpresa($empresa), 'empresa', fn () => false) as $bloco) {
            foreach ($bloco['itens'] as $item) {
                $resultado[$bloco['sistema']['codigo']][$item['chave']] = $item['vale'];
            }
        }

        return $resultado;
    }

    /**
     * @return list<array{0: string, 1: string|null, 2: Collection<int, mixed>}>
     */
    private static function camadasDaEmpresa(Empresa $empresa): array
    {
        $camadas = [['empresa', null, self::valores('empresa_id', [$empresa->id])]];

        // A principal primeiro; as outras em ordem de nome (a relação já vem nessa ordem).
        foreach ($empresa->areas()->get() as $area) {
            /** @var AreaDeAtuacao $area */
            $camadas[] = ['area', $area->nome, self::valores('area_de_atuacao_id', [$area->id])];
        }

        $camadas[] = ['tipo', null, self::valores('tipo_de_empresa_id', [$empresa->tipo_de_empresa_id])];

        return $camadas;
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, mixed> valor por id do item
     */
    private static function valores(string $coluna, array $ids): Collection
    {
        return ValorConfigurado::query()->whereIn($coluna, $ids)->get()
            ->mapWithKeys(fn (ValorConfigurado $v) => [$v->item_configuravel_id => $v->valor]);
    }

    /**
     * @return Collection<int, Sistema>
     */
    private static function sistemasComItens(): Collection
    {
        return Sistema::query()->whereHas('itens')->with('itens')->orderBy('nome')->get();
    }

    /**
     * @param  Collection<int, Sistema>  $sistemas
     * @param  list<array{0: string, 1: string|null, 2: Collection<int, mixed>}>  $camadas  do mais específico ao mais geral
     * @param  callable(ItemConfiguravel): bool  $editavel
     * @return list<array<string, mixed>>
     */
    private static function montar(Collection $sistemas, array $camadas, string $nivel, callable $editavel): array
    {
        $proprios = collect($camadas)->first(fn (array $c) => $c[0] === $nivel)[2] ?? collect();

        return array_values($sistemas->map(fn (Sistema $sistema) => [
            'sistema' => $sistema->only(['id', 'nome', 'codigo']),
            'itens' => $sistema->itens->map(function (ItemConfiguravel $item) use ($camadas, $proprios, $editavel) {
                $vale = $item->padrao;
                $origem = 'padrao';
                $origemNome = null;

                foreach ($camadas as [$qual, $nome, $valores]) {
                    if ($valores->has($item->id)) {
                        $vale = $valores->get($item->id);
                        $origem = $qual;
                        $origemNome = $nome;
                        break;
                    }
                }

                return [
                    ...$item->paraATela(),
                    'proprio' => $proprios->get($item->id),
                    'temProprio' => $proprios->has($item->id),
                    'vale' => $vale,
                    'origem' => $origem,
                    'origemNome' => $origemNome,
                    'editavel' => $editavel($item),
                ];
            })->values()->all(),
        ])->all());
    }
}
