<script setup lang="ts">
import { ChevronLeft, ChevronRight, RotateCcw } from '@lucide/vue';
import { computed, useId } from 'vue';
import { Button } from '@/components/ui/button';
import {
    listaForaDoPadrao,
    paginasVisiveis,
    textoDoIntervalo,
} from '@/lib/listas';
import type { ControleDaLista, PaginaDaLista } from '@/lib/listas';

const props = defineProps<{
    pagina: Pick<
        PaginaDaLista,
        'current_page' | 'last_page' | 'total' | 'from' | 'to'
    >;
    lista: ControleDaLista;
    /** As listas de ordem manual já têm o "Voltar à ordem manual" (`AvisoDaOrdemManual`). */
    semVoltarAoPadrao?: boolean;
}>();

const id = useId();
const estado = computed(() => props.lista.estado());
const numeros = computed(() =>
    paginasVisiveis(props.pagina.current_page, props.pagina.last_page),
);
/** "Voltar a lista ao padrão": só com a ordem, a página ou os itens por página fora do padrão. */
const foraDoPadrao = computed(
    () =>
        !props.semVoltarAoPadrao &&
        listaForaDoPadrao(estado.value, props.pagina.current_page),
);
/** O seletor só aparece quando mudar os itens por página muda algo. */
const comSeletor = computed(
    () =>
        props.pagina.total > Math.min(...estado.value.opcoes) ||
        estado.value.porPagina !== estado.value.porPaginaPadrao,
);
</script>

<!--
    O rodapé de uma lista (o padrão do Encorpus): "1–25 de 312", as páginas (anterior, os
    números e a próxima), "Voltar a lista ao padrão" (com a ordem, a página ou os itens por página
    fora do padrão) e os itens por página. Com uma página só, mostra só a contagem.
-->
<template>
    <div
        class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-border px-5 py-3 text-[13px] text-muted-foreground"
        data-test="rodape-da-lista"
    >
        <p aria-live="polite">{{ textoDoIntervalo(pagina) }}</p>

        <nav
            v-if="pagina.last_page > 1"
            :aria-label="`Páginas da lista (página ${pagina.current_page} de ${pagina.last_page})`"
            class="flex flex-wrap items-center gap-1"
        >
            <Button
                variant="ghost"
                size="sm"
                class="h-8 px-2"
                :aria-disabled="pagina.current_page <= 1 ? 'true' : undefined"
                data-test="pagina-anterior"
                @click="
                    pagina.current_page > 1 &&
                    lista.irParaPagina(pagina.current_page - 1)
                "
            >
                <ChevronLeft class="size-4" aria-hidden="true" />
                Anterior
            </Button>
            <template v-for="(numero, indice) in numeros" :key="indice">
                <span v-if="numero === '…'" class="px-1" aria-hidden="true"
                    >…</span
                >
                <Button
                    v-else
                    :variant="
                        numero === pagina.current_page ? 'outline' : 'ghost'
                    "
                    size="sm"
                    class="h-8 min-w-8 px-2 tabular-nums"
                    :aria-current="
                        numero === pagina.current_page ? 'page' : undefined
                    "
                    :aria-label="`Página ${numero}`"
                    :data-test="`pagina-${numero}`"
                    @click="
                        numero !== pagina.current_page &&
                        lista.irParaPagina(numero)
                    "
                >
                    {{ numero }}
                </Button>
            </template>
            <Button
                variant="ghost"
                size="sm"
                class="h-8 px-2"
                :aria-disabled="
                    pagina.current_page >= pagina.last_page ? 'true' : undefined
                "
                data-test="pagina-seguinte"
                @click="
                    pagina.current_page < pagina.last_page &&
                    lista.irParaPagina(pagina.current_page + 1)
                "
            >
                Próxima
                <ChevronRight class="size-4" aria-hidden="true" />
            </Button>
        </nav>

        <Button
            v-if="foraDoPadrao"
            variant="ghost"
            size="sm"
            class="h-8 px-2"
            data-test="voltar-lista-ao-padrao"
            @click="lista.voltarAoPadrao()"
        >
            <RotateCcw class="size-3.5" aria-hidden="true" />
            Voltar a lista ao padrão
        </Button>

        <div v-if="comSeletor" class="flex items-center gap-2">
            <label :for="`${id}-por-pagina`">Itens por página</label>
            <select
                :id="`${id}-por-pagina`"
                :value="estado.porPagina"
                class="h-8 rounded-md border border-input bg-card px-2 text-[13px] text-foreground shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring"
                data-test="itens-por-pagina"
                @change="
                    lista.mudarPorPagina(
                        Number(($event.target as HTMLSelectElement).value),
                    )
                "
            >
                <option
                    v-for="opcao in estado.opcoes"
                    :key="opcao"
                    :value="opcao"
                >
                    {{ opcao }}
                </option>
            </select>
        </div>
    </div>
</template>
