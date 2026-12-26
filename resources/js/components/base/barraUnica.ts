import type { InjectionKey } from 'vue';
import {
    computed,
    inject,
    markRaw,
    onBeforeUnmount,
    provide,
    reactive,
} from 'vue';

/**
 * Uma barra de ações só para a tela que tem mais de um formulário (padrão em
 * docs/PADROES-DE-INTERFACE.md, "Barra de ações": "Uma barra por tela"). A tela cria a barra
 * (`criarBarraUnica`) e mostra um `BarraDeAcoes` com `enviar="clique"`; cada formulário de dentro
 * entra como uma parte (`usarParteDaBarra`) e deixa de mostrar a barra dele. "Salvar" grava só as
 * partes alteradas, uma depois da outra (para na primeira que volta com erro); "Descartar" devolve
 * todas ao gravado.
 */
export type ParteDaBarra = {
    /** A parte está na tela com campos que gravam (sem isso, não conta para mostrar a barra). */
    ativa?: () => boolean;
    alterado: () => boolean;
    processando: () => boolean;
    /** Grava a parte; resolve `true` quando gravou, `false` quando voltou com erro. */
    salvar: () => Promise<boolean>;
    descartar: () => void;
};

type Registro = (parte: ParteDaBarra) => () => void;

const CHAVE: InjectionKey<Registro> = Symbol('barra-unica');

export function criarBarraUnica() {
    const partes = reactive<ParteDaBarra[]>([]);
    const ativas = computed(() =>
        partes.filter((p) => (p.ativa ? p.ativa() : true)),
    );
    let salvando = false;

    provide(CHAVE, (parte) => {
        const crua = markRaw(parte);
        partes.push(crua);

        return () => {
            const i = partes.indexOf(crua);

            if (i >= 0) {
                partes.splice(i, 1);
            }
        };
    });

    async function salvar(): Promise<void> {
        if (salvando) {
            return;
        }

        salvando = true;

        try {
            // Uma cópia: a lista pode mudar enquanto as partes salvam.
            for (const parte of ativas.value.slice()) {
                if (parte.alterado() && !(await parte.salvar())) {
                    break;
                }
            }
        } finally {
            salvando = false;
        }
    }

    return {
        /** Há na tela alguma parte que grava (sem nenhuma, a tela não mostra a barra). */
        temPartes: computed(() => ativas.value.length > 0),
        alterado: computed(() => ativas.value.some((p) => p.alterado())),
        processando: computed(() => ativas.value.some((p) => p.processando())),
        salvar,
        descartar: () => ativas.value.forEach((p) => p.descartar()),
    };
}

/**
 * Põe o formulário na barra única da tela, quando a tela tem uma. Devolve `true` quando entrou
 * (o formulário não mostra a barra dele) e `false` quando está sozinho na tela (mostra a dele).
 */
export function usarParteDaBarra(parte: ParteDaBarra): boolean {
    const registrar = inject(CHAVE, null);

    if (!registrar) {
        return false;
    }

    onBeforeUnmount(registrar(parte));

    return true;
}
