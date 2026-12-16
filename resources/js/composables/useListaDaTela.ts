import { router } from '@inertiajs/vue3';
import type { ComputedRef } from 'vue';
import { computed, ref, watch } from 'vue';
import { ordenarEPaginar, parametrosDaLista, proximaOrdem } from '@/lib/listas';
import type {
    ControleDaLista,
    EstadoDaLista,
    PaginaDaLista,
    Sentido,
} from '@/lib/listas';

type Opcoes = {
    /** As props que a mudança recarrega (sem elas, a página inteira). */
    only?: string[];
};

/**
 * O controle de uma lista ordenada e paginada no servidor (`ListaDaTela`): cada mudança troca
 * os parâmetros da URL (os outros, como a busca e os filtros, ficam). A rolagem fica (é uma
 * ação dentro da mesma tela).
 */
export function useListaDaTela(
    estado: () => EstadoDaLista,
    opcoes: Opcoes = {},
): ControleDaLista {
    function visitar(mudanca: Parameters<typeof parametrosDaLista>[2]): void {
        const atuais = Object.fromEntries(
            new URLSearchParams(window.location.search).entries(),
        );
        const parametros = parametrosDaLista(atuais, estado(), mudanca);

        router.get(window.location.pathname, parametros, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            ...(opcoes.only ? { only: opcoes.only } : {}),
        });
    }

    return {
        estado,
        ordenarPor: (coluna) => visitar(proximaOrdem(estado(), coluna)),
        definirOrdem: (coluna, sentido) =>
            visitar({ ordenar: coluna, sentido }),
        irParaPagina: (pagina) => visitar({ pagina }),
        mudarPorPagina: (porPagina) => visitar({ porPagina }),
        voltarAoPadrao: () =>
            visitar({
                ordenar: null,
                porPagina: estado().porPaginaPadrao,
                pagina: 1,
            }),
    };
}

const PREFIXO_DA_MEMORIA = 'ecossistema:lista:';

type EstadoGuardado = {
    ordenar: string | null;
    sentido: Sentido;
    pagina: number;
    porPagina: number;
};

function lerGuardado(chave: string): Partial<EstadoGuardado> {
    try {
        const texto = window.sessionStorage.getItem(PREFIXO_DA_MEMORIA + chave);

        return texto ? (JSON.parse(texto) as Partial<EstadoGuardado>) : {};
    } catch {
        return {};
    }
}

function guardar(chave: string, estado: EstadoGuardado): void {
    try {
        window.sessionStorage.setItem(
            PREFIXO_DA_MEMORIA + chave,
            JSON.stringify(estado),
        );
    } catch {
        // Armazenamento bloqueado: a lista funciona sem lembrar.
    }
}

type OpcoesDaMemoria<T> = {
    /** O nome da lista para lembrar a ordem e a página (ex.: "ficha:contratos"). */
    chave: string;
    /** As colunas que se ordenam e como ler o valor de cada uma. */
    valores: Record<string, (item: T) => unknown>;
    /** Itens por página (o padrão é o primeiro). */
    opcoes?: number[];
};

/**
 * Uma lista que chegou inteira (as abas da ficha, dentro da gaveta, que não tem URL própria):
 * ordena e pagina na tela, com o mesmo controle e os mesmos componentes das listas do servidor.
 * A ordem e a página ficam no sessionStorage, como o estado das telas (somem no "Sair").
 */
export function useListaNaMemoria<T>(
    itens: () => T[],
    opcoes: OpcoesDaMemoria<T>,
): { controle: ControleDaLista; pagina: ComputedRef<PaginaDaLista<T>> } {
    const porPaginaOpcoes = opcoes.opcoes ?? [10, 25, 50];
    const guardado = lerGuardado(opcoes.chave);
    const colunas = Object.keys(opcoes.valores);
    const ordenar = ref<string | null>(
        guardado.ordenar && colunas.includes(guardado.ordenar)
            ? guardado.ordenar
            : null,
    );
    const sentido = ref<Sentido>(guardado.sentido === 'desc' ? 'desc' : 'asc');
    const pagina = ref(
        guardado.pagina && guardado.pagina > 0 ? guardado.pagina : 1,
    );
    const porPagina = ref(
        guardado.porPagina && porPaginaOpcoes.includes(guardado.porPagina)
            ? guardado.porPagina
            : porPaginaOpcoes[0],
    );

    watch([ordenar, sentido, pagina, porPagina], () =>
        guardar(opcoes.chave, {
            ordenar: ordenar.value,
            sentido: sentido.value,
            pagina: pagina.value,
            porPagina: porPagina.value,
        }),
    );

    const estado = (): EstadoDaLista => ({
        prefixo: '',
        ordenar: ordenar.value,
        sentido: sentido.value,
        porPagina: porPagina.value,
        porPaginaPadrao: porPaginaOpcoes[0],
        opcoes: porPaginaOpcoes,
        colunas,
    });

    const resultado = computed(() =>
        ordenarEPaginar(itens(), estado(), pagina.value, opcoes.valores),
    );

    const definir = (coluna: string | null, novo: Sentido): void => {
        ordenar.value = coluna;
        sentido.value = coluna ? novo : 'asc';
        pagina.value = 1;
    };

    return {
        controle: {
            estado,
            ordenarPor: (coluna) => {
                const proxima = proximaOrdem(estado(), coluna);
                definir(proxima.ordenar, proxima.sentido);
            },
            definirOrdem: definir,
            irParaPagina: (numero) => {
                pagina.value = numero;
            },
            mudarPorPagina: (numero) => {
                porPagina.value = numero;
                pagina.value = 1;
            },
            voltarAoPadrao: () => {
                definir(null, 'asc');
                porPagina.value = porPaginaOpcoes[0];
            },
        },
        pagina: resultado,
    };
}
