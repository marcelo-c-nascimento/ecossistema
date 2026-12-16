/**
 * Ordenação e paginação das listas (o padrão do Encorpus): as funções puras do mecanismo
 * único. O servidor ordena e pagina (`App\Support\Listas\ListaDaTela`); a tela só monta os
 * parâmetros da URL (`ordenar`, `sentido`, `pagina`, `por_pagina`, com o prefixo da lista) e
 * desenha o título ordenável, o rodapé e o "Ordenar por" do celular. As listas que já chegam
 * inteiras (as abas da ficha) usam {@see ordenarEPaginar} com o mesmo estado.
 */

export type Sentido = 'asc' | 'desc';

/** O estado de uma lista, como o servidor o manda (`ListaDaTela::paraATela`). */
export type EstadoDaLista = {
    prefixo: string;
    ordenar: string | null;
    sentido: Sentido;
    porPagina: number;
    porPaginaPadrao: number;
    opcoes: number[];
    /** As colunas que se ordenam (as outras ficam com o título comum). */
    colunas: string[];
};

/** A página de uma lista paginada (o JSON do paginador do Laravel). */
export type PaginaDaLista<T = unknown> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

/** Uma coluna para o "Ordenar por" do celular. */
export type OpcaoDeOrdem = { coluna: string; rotulo: string };

/** O controle de uma lista, igual para as do servidor e as da memória. */
export type ControleDaLista = {
    estado: () => EstadoDaLista;
    /** O clique no título: crescente, decrescente e, no terceiro, a ordem padrão. */
    ordenarPor: (coluna: string) => void;
    /** O "Ordenar por" do celular: a coluna (ou null, a ordem padrão) e o sentido. */
    definirOrdem: (coluna: string | null, sentido: Sentido) => void;
    irParaPagina: (pagina: number) => void;
    mudarPorPagina: (porPagina: number) => void;
    /** "Voltar a lista ao padrão": a ordem padrão, a página 1 e os itens por página padrão. */
    voltarAoPadrao: () => void;
};

/** A ordem depois do clique no título: crescente → decrescente → a ordem padrão. */
export function proximaOrdem(
    estado: Pick<EstadoDaLista, 'ordenar' | 'sentido'>,
    coluna: string,
): { ordenar: string | null; sentido: Sentido } {
    if (estado.ordenar !== coluna) {
        return { ordenar: coluna, sentido: 'asc' };
    }

    return estado.sentido === 'asc'
        ? { ordenar: coluna, sentido: 'desc' }
        : { ordenar: null, sentido: 'asc' };
}

/** O `aria-sort` do título: só a coluna ordenada diz o sentido. */
export function ariaSort(
    estado: Pick<EstadoDaLista, 'ordenar' | 'sentido'>,
    coluna: string,
): 'ascending' | 'descending' | 'none' {
    if (estado.ordenar !== coluna) {
        return 'none';
    }

    return estado.sentido === 'asc' ? 'ascending' : 'descending';
}

/**
 * Os parâmetros da URL depois de uma mudança: a ordem e os itens por página voltam à página 1;
 * o valor padrão sai da URL (o endereço fica limpo e o estado guardado também).
 */
export function parametrosDaLista(
    atuais: Record<string, string>,
    estado: Pick<EstadoDaLista, 'prefixo' | 'porPaginaPadrao'>,
    mudanca: {
        ordenar?: string | null;
        sentido?: Sentido;
        pagina?: number;
        porPagina?: number;
    },
): Record<string, string> {
    const p = estado.prefixo;
    const resultado = { ...atuais };
    const definir = (chave: string, valor: string | null): void => {
        if (valor === null) {
            delete resultado[p + chave];
        } else {
            resultado[p + chave] = valor;
        }
    };

    if ('ordenar' in mudanca) {
        definir('ordenar', mudanca.ordenar ?? null);
        definir(
            'sentido',
            mudanca.ordenar && mudanca.sentido === 'desc' ? 'desc' : null,
        );
        definir('pagina', null);
    }

    if (mudanca.porPagina !== undefined) {
        definir(
            'por_pagina',
            mudanca.porPagina === estado.porPaginaPadrao
                ? null
                : String(mudanca.porPagina),
        );
        definir('pagina', null);
    }

    if (mudanca.pagina !== undefined) {
        definir('pagina', mudanca.pagina > 1 ? String(mudanca.pagina) : null);
    }

    return resultado;
}

/**
 * Se a lista está fora do padrão (ordenada por uma coluna, fora da página 1 ou com outros itens
 * por página): é quando o rodapé mostra "Voltar a lista ao padrão".
 */
export function listaForaDoPadrao(
    estado: Pick<EstadoDaLista, 'ordenar' | 'porPagina' | 'porPaginaPadrao'>,
    paginaAtual: number,
): boolean {
    return (
        estado.ordenar !== null ||
        paginaAtual > 1 ||
        estado.porPagina !== estado.porPaginaPadrao
    );
}

/**
 * O rodapé das listas que o escondem com uma página só aparece também quando a lista está fora
 * do padrão (para o "Voltar a lista ao padrão").
 */
export function rodapeDaListaVisivel(
    pagina: Pick<PaginaDaLista, 'current_page' | 'last_page'>,
    lista: Pick<ControleDaLista, 'estado'>,
): boolean {
    return (
        pagina.last_page > 1 ||
        listaForaDoPadrao(lista.estado(), pagina.current_page)
    );
}

/** Se o parâmetro é a página de uma lista (`pagina`, `t2_pagina`; não os itens por página). */
export function ehParametroDePagina(chave: string): boolean {
    return /(^|_)pagina$/.test(chave) && !/(^|_)por_pagina$/.test(chave);
}

/**
 * A ordem e os itens por página de cada lista da URL, sem a página (a lista muda). É o que todo
 * filtro e toda busca levam junto, também nas telas com mais de uma lista (os prefixos).
 */
export function ordemDasListas(
    parametros: Record<string, string>,
): Record<string, string> {
    return Object.fromEntries(
        Object.entries(parametros).filter(
            ([chave]) =>
                ehParametroDeLista(chave) && !ehParametroDePagina(chave),
        ),
    );
}

/**
 * "Limpar filtros": tira a busca e os filtros e volta à página 1 (a lista muda), mas mantém a
 * ordem e os itens por página de cada lista, e o que a tela pede para manter (a aba).
 */
export function parametrosAoLimparOsFiltros(
    parametros: Record<string, string>,
    manter: string[],
): Record<string, string> {
    return {
        ...Object.fromEntries(
            Object.entries(parametros).filter(([chave]) =>
                manter.includes(chave),
            ),
        ),
        ...ordemDasListas(parametros),
    };
}

/** Se o parâmetro é da ordem ou da página de uma lista (não conta como filtro). */
export function ehParametroDeLista(chave: string): boolean {
    return /(^|_)(ordenar|sentido|pagina|por_pagina)$/.test(chave);
}

/** "1–25 de 312" (ou "312 itens" quando cabe numa página só). */
export function textoDoIntervalo(
    pagina: Pick<PaginaDaLista, 'from' | 'to' | 'total' | 'last_page'>,
): string {
    if (pagina.total === 0) {
        return 'Nenhum item';
    }

    if (pagina.last_page <= 1) {
        return pagina.total === 1 ? '1 item' : `${pagina.total} itens`;
    }

    return `${pagina.from ?? 0}–${pagina.to ?? 0} de ${pagina.total}`;
}

/** Os números de página do rodapé: a primeira, a última e as vizinhas da atual, com "…" no meio. */
export function paginasVisiveis(
    atual: number,
    ultima: number,
): (number | '…')[] {
    if (ultima <= 7) {
        return Array.from({ length: ultima }, (_, indice) => indice + 1);
    }

    const perto = new Set([1, ultima, atual - 1, atual, atual + 1]);
    const numeros = [...perto]
        .filter((numero) => numero >= 1 && numero <= ultima)
        .sort((a, b) => a - b);
    const resultado: (number | '…')[] = [];

    numeros.forEach((numero, indice) => {
        if (indice > 0 && numero - numeros[indice - 1] > 1) {
            resultado.push('…');
        }

        resultado.push(numero);
    });

    return resultado;
}

/** O texto para comparar: sem acento e sem diferença de maiúsculas, como o servidor. */
function normalizar(texto: string): string {
    return texto
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

function chaveDeOrdem(valor: unknown): number | string | null {
    if (valor === null || valor === undefined || valor === '') {
        return null;
    }

    if (typeof valor === 'object' && valor !== null) {
        const objeto = valor as { texto?: unknown; nome?: unknown };

        return chaveDeOrdem(objeto.texto ?? objeto.nome ?? null);
    }

    if (typeof valor === 'number') {
        return valor;
    }

    if (typeof valor === 'boolean') {
        return valor ? 1 : 0;
    }

    if (typeof valor !== 'string') {
        return null;
    }

    return /^-?\d+(\.\d+)?$/.test(valor) ? Number(valor) : normalizar(valor);
}

/**
 * Ordena e pagina uma lista que já chegou inteira, com a regra do servidor: os vazios por
 * último, os números como números, os textos sem acento; o empate mantém a ordem de chegada.
 */
export function ordenarEPaginar<T>(
    itens: T[],
    estado: Pick<EstadoDaLista, 'ordenar' | 'sentido' | 'porPagina'>,
    pagina: number,
    valores: Record<string, (item: T) => unknown>,
): PaginaDaLista<T> {
    let ordenados = itens.map((item, indice) => ({ item, indice }));
    const extrator = estado.ordenar ? valores[estado.ordenar] : undefined;

    if (extrator) {
        const sinal = estado.sentido === 'desc' ? -1 : 1;
        ordenados = ordenados
            .map((linha) => ({
                ...linha,
                chave: chaveDeOrdem(extrator(linha.item)),
            }))
            .sort((a, b) => {
                if (a.chave === null || b.chave === null) {
                    return a.chave === b.chave
                        ? a.indice - b.indice
                        : a.chave === null
                          ? 1
                          : -1;
                }

                const comparacao =
                    typeof a.chave === 'number' && typeof b.chave === 'number'
                        ? a.chave - b.chave
                        : String(a.chave) < String(b.chave)
                          ? -1
                          : String(a.chave) > String(b.chave)
                            ? 1
                            : 0;

                return sinal * comparacao || a.indice - b.indice;
            });
    }

    const total = ordenados.length;
    const ultima = Math.max(1, Math.ceil(total / estado.porPagina));
    const atual = Math.min(Math.max(1, pagina), ultima);
    const inicio = (atual - 1) * estado.porPagina;
    const data = ordenados
        .slice(inicio, inicio + estado.porPagina)
        .map((linha) => linha.item);

    return {
        data,
        current_page: atual,
        last_page: ultima,
        per_page: estado.porPagina,
        total,
        from: total === 0 ? null : inicio + 1,
        to: total === 0 ? null : inicio + data.length,
    };
}

/** O estado de uma lista que não veio (a aba fechada): nada se ordena. */
export const ESTADO_SEM_LISTA: EstadoDaLista = {
    prefixo: '',
    ordenar: null,
    sentido: 'asc',
    porPagina: 25,
    porPaginaPadrao: 25,
    opcoes: [25, 50, 100],
    colunas: [],
};

/**
 * A ordem e os itens por página atuais, para os filtros da tela levarem junto: mudar um filtro
 * ou a busca volta à página 1, mas mantém a ordem escolhida.
 */
export function parametrosDaOrdem(
    estado: Pick<
        EstadoDaLista,
        'prefixo' | 'ordenar' | 'sentido' | 'porPagina' | 'porPaginaPadrao'
    > | null,
): Record<string, string> {
    if (!estado) {
        return {};
    }

    const p = estado.prefixo;

    return {
        ...(estado.ordenar ? { [`${p}ordenar`]: estado.ordenar } : {}),
        ...(estado.ordenar && estado.sentido === 'desc'
            ? { [`${p}sentido`]: 'desc' }
            : {}),
        ...(estado.porPagina !== estado.porPaginaPadrao
            ? { [`${p}por_pagina`]: String(estado.porPagina) }
            : {}),
    };
}
