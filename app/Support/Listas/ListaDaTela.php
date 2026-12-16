<?php

namespace App\Support\Listas;

use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder as ContratoDoBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * O mecanismo único de ordenação e paginação das listas (o padrão do Encorpus): a coluna, o
 * sentido, a página e os itens por página vêm da URL (`ordenar`, `sentido`, `pagina`,
 * `por_pagina`, com um prefixo quando a tela tem mais de uma lista), e a tela os guarda como os
 * filtros (`useEstadoDaTela`).
 *
 * Cada lista declara as colunas que se ordenam numa lista fechada: a coluna desconhecida cai na
 * ordem padrão, que é a da consulta (ou da coleção) como o controller a montou. Com uma coluna
 * escolhida, os vazios ficam por último nos dois sentidos e o id desempata, para nenhuma linha
 * pular de página. Nenhuma lista ordena pelo CPF; o nome da pessoa é o normalizado (sem acento).
 *
 * Duas formas: no banco ({@see ordenar()} e {@see paginar()}, as colunas são expressões SQL do
 * código ou closures que recebem a consulta e o sentido) ou na memória ({@see colecao()}, para as
 * listas montadas em PHP: as colunas são a chave da linha ou uma closure que devolve o valor).
 */
final class ListaDaTela
{
    /** Itens por página das listas (o padrão é o primeiro, menos onde a lista diz outro). */
    public const POR_PAGINA = [25, 50, 100];

    /** As listas curtas (as abas da ficha): 10 por página. */
    public const POR_PAGINA_CURTA = [10, 25, 50];

    /**
     * @param  array<string, mixed>  $colunas
     * @param  'asc'|'desc'  $sentido
     * @param  list<int>  $opcoes
     */
    private function __construct(
        public readonly string $prefixo,
        private readonly array $colunas,
        public readonly ?string $ordenar,
        public readonly string $sentido,
        public readonly int $pagina,
        public readonly int $porPagina,
        public readonly array $opcoes,
        public readonly int $porPaginaPadrao,
    ) {}

    /**
     * @param  array<string, mixed>  $colunas  a coluna da tela => a expressão SQL (ou closure) que a ordena; na memória, a chave da linha (ou closure)
     * @param  list<int>  $opcoes
     */
    public static function doPedido(Request $request, array $colunas, string $prefixo = '', ?int $porPagina = null, array $opcoes = self::POR_PAGINA): self
    {
        $ordenar = $request->query($prefixo.'ordenar');
        $ordenar = is_string($ordenar) && array_key_exists($ordenar, $colunas) ? $ordenar : null;
        $sentido = $request->query($prefixo.'sentido') === 'desc' ? 'desc' : 'asc';
        $padrao = $porPagina !== null && in_array($porPagina, $opcoes, true) ? $porPagina : $opcoes[0];
        $pedido = $request->query($prefixo.'por_pagina');
        $porPaginaEscolhido = is_string($pedido) && ctype_digit($pedido) && in_array((int) $pedido, $opcoes, true) ? (int) $pedido : $padrao;
        $pagina = $request->query($prefixo.'pagina');

        return new self(
            prefixo: $prefixo,
            colunas: $colunas,
            ordenar: $ordenar,
            sentido: $ordenar === null ? 'asc' : $sentido,
            pagina: is_string($pagina) && ctype_digit($pagina) && (int) $pagina > 0 ? min((int) $pagina, 100000) : 1,
            porPagina: $porPaginaEscolhido,
            opcoes: $opcoes,
            porPaginaPadrao: $padrao,
        );
    }

    /**
     * A ordem escolhida na consulta (sem escolha, a da consulta fica como está). A coluna é uma
     * expressão SQL fixa do código (nunca vinda da URL) ou uma closure `(consulta, sentido)`.
     *
     * @template TConsulta of ContratoDoBuilder
     *
     * @param  TConsulta  $consulta
     * @return TConsulta
     */
    public function ordenar(ContratoDoBuilder $consulta): ContratoDoBuilder
    {
        if ($this->ordenar === null) {
            return $consulta;
        }

        /** @var literal-string|Closure $coluna A expressão vem da lista fechada do código, nunca da URL. */
        $coluna = $this->colunas[$this->ordenar];
        $consulta->reorder();

        if ($coluna instanceof Closure) {
            $coluna($consulta, $this->sentido);
        } else {
            $consulta->orderByRaw($coluna.' '.$this->sentido.' nulls last');
        }

        if ($consulta instanceof Builder) {
            $consulta->orderBy($consulta->getModel()->getQualifiedKeyName(), $this->sentido);
        }

        return $consulta;
    }

    /**
     * Ordena e pagina a consulta. A página além da última volta à última (a lista que encolheu
     * por um filtro ou por uma exclusão não fica vazia).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $consulta
     * @return LengthAwarePaginator<int, TModel>
     */
    public function paginar(Builder $consulta): LengthAwarePaginator
    {
        $this->ordenar($consulta);
        $paginador = (clone $consulta)->paginate($this->porPagina, ['*'], $this->prefixo.'pagina', $this->pagina);

        if ($paginador->isEmpty() && $paginador->currentPage() > 1 && $paginador->total() > 0) {
            $paginador = $consulta->paginate($this->porPagina, ['*'], $this->prefixo.'pagina', $paginador->lastPage());
        }

        return $paginador->withQueryString();
    }

    /**
     * Ordena (sem escolha, na ordem em que as linhas vieram) e pagina uma lista montada na memória.
     *
     * @template TLinha
     *
     * @param  iterable<TLinha>  $linhas
     * @return LengthAwarePaginator<int, TLinha>
     */
    public function colecao(iterable $linhas, bool $paginar = true): LengthAwarePaginator
    {
        $itens = Collection::make($linhas)->values();

        if ($this->ordenar !== null) {
            $extrator = $this->colunas[$this->ordenar];
            $valor = $extrator instanceof Closure
                ? $extrator
                : fn (mixed $linha): mixed => data_get($linha, (string) $extrator);
            $itens = self::ordenarNaMemoria($itens, $valor, $this->sentido);
        }

        $total = $itens->count();
        $porPagina = $paginar ? $this->porPagina : max(1, $total);
        $ultima = max(1, (int) ceil($total / $porPagina));
        $pagina = $paginar ? min($this->pagina, $ultima) : 1;

        return (new LengthAwarePaginator(
            $itens->slice(($pagina - 1) * $porPagina, $porPagina)->values(),
            $total,
            $porPagina,
            $pagina,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => $this->prefixo.'pagina'],
        ))->withQueryString();
    }

    /**
     * A ordem na memória: os vazios por último, os números como números, os textos sem acento e sem
     * diferença de maiúsculas; o empate mantém a ordem em que vieram.
     *
     * @template TLinha
     *
     * @param  Collection<int, TLinha>  $itens
     * @param  Closure(TLinha): mixed  $valor
     * @return Collection<int, TLinha>
     */
    public static function ordenarNaMemoria(Collection $itens, Closure $valor, string $sentido): Collection
    {
        $chaves = $itens->map(fn (mixed $linha, int $indice): array => [$indice, self::chaveDeOrdem($valor($linha))])->all();

        usort($chaves, function (array $a, array $b) use ($sentido): int {
            [$indiceA, $valorA] = $a;
            [$indiceB, $valorB] = $b;

            if ($valorA === null || $valorB === null) {
                return $valorA === $valorB ? $indiceA <=> $indiceB : ($valorA === null ? 1 : -1);
            }

            $comparacao = is_string($valorA) || is_string($valorB) ? strcmp((string) $valorA, (string) $valorB) : $valorA <=> $valorB;

            return ($sentido === 'desc' ? -$comparacao : $comparacao) ?: $indiceA <=> $indiceB;
        });

        return Collection::make(array_map(fn (array $chave): mixed => $itens[$chave[0]], $chaves));
    }

    /** O valor de uma célula para comparar: o texto do link, o número do dinheiro, o texto normalizado. */
    private static function chaveDeOrdem(mixed $valor): int|float|string|null
    {
        if (is_array($valor)) {
            $valor = $valor['texto'] ?? $valor['nome'] ?? null;
        }

        if ($valor instanceof \DateTimeInterface) {
            return $valor->getTimestamp();
        }

        if ($valor instanceof \BackedEnum) {
            $valor = $valor->value;
        }

        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_bool($valor)) {
            return (int) $valor;
        }

        if (is_int($valor) || is_float($valor)) {
            return $valor;
        }

        $texto = (string) $valor;

        // "1234.56" (o dinheiro do servidor) e "12" comparam como números.
        return is_numeric($texto) ? (float) $texto : Str::lower(trim(Str::ascii($texto)));
    }

    /**
     * O estado para a tela (o título ordenável, o rodapé e o "Ordenar por" do celular).
     *
     * @return array{prefixo: string, ordenar: string|null, sentido: string, porPagina: int, porPaginaPadrao: int, opcoes: list<int>, colunas: list<string>}
     */
    public function paraATela(): array
    {
        return [
            'prefixo' => $this->prefixo,
            'ordenar' => $this->ordenar,
            'sentido' => $this->sentido,
            'porPagina' => $this->porPagina,
            'porPaginaPadrao' => $this->porPaginaPadrao,
            'opcoes' => $this->opcoes,
            'colunas' => array_keys($this->colunas),
        ];
    }

    /**
     * O rodapé de uma página sem os itens, para as listas que mandam os itens à parte.
     *
     * @param  LengthAwarePaginator<int, mixed>  $pagina
     * @return array{current_page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}
     */
    public static function meta(LengthAwarePaginator $pagina): array
    {
        return ['current_page' => $pagina->currentPage(), 'last_page' => $pagina->lastPage(), 'per_page' => $pagina->perPage(), 'total' => $pagina->total(), 'from' => $pagina->firstItem(), 'to' => $pagina->lastItem()];
    }

    /** Se a lista está numa ordem escolhida (não a padrão): as listas de ordem manual escondem o subir e descer. */
    public function ordenada(): bool
    {
        return $this->ordenar !== null;
    }
}
