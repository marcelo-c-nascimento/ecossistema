<script setup lang="ts">
import { ArrowDown, ArrowUp, ChevronsUpDown } from '@lucide/vue';
import { computed } from 'vue';
import { ariaSort } from '@/lib/listas';
import type { ControleDaLista } from '@/lib/listas';

const props = defineProps<{
    /** A coluna como o servidor a conhece; sem ela (ou fora das ordenáveis), o título é comum. */
    coluna?: string;
    lista: ControleDaLista;
}>();

const ordenavel = computed(
    () =>
        props.coluna !== undefined &&
        props.lista.estado().colunas.includes(props.coluna),
);
const sentido = computed(() =>
    props.coluna ? ariaSort(props.lista.estado(), props.coluna) : 'none',
);
</script>

<!--
    O título de uma coluna (o padrão do Encorpus): ordenável quando a lista diz, com o botão
    (teclado e leitor de tela), a seta do sentido e o `aria-sort` na coluna ordenada. Clicar
    ordena em ordem crescente; de novo, decrescente; na terceira vez, volta à ordem padrão.
-->
<template>
    <th
        scope="col"
        :aria-sort="ordenavel && sentido !== 'none' ? sentido : undefined"
    >
        <button
            v-if="ordenavel"
            type="button"
            class="-mx-1 inline-flex max-w-full flex-wrap items-center gap-1 rounded-sm px-1 text-inherit outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
            :data-test="`ordenar-${coluna}`"
            @click="lista.ordenarPor(coluna!)"
        >
            <slot />
            <ArrowUp
                v-if="sentido === 'ascending'"
                class="size-3.5 shrink-0"
                aria-hidden="true"
            />
            <ArrowDown
                v-else-if="sentido === 'descending'"
                class="size-3.5 shrink-0"
                aria-hidden="true"
            />
            <ChevronsUpDown
                v-else
                class="size-3.5 shrink-0 opacity-40"
                aria-hidden="true"
            />
            <span class="sr-only">
                {{
                    sentido === 'ascending'
                        ? ', em ordem crescente; clique para decrescente'
                        : sentido === 'descending'
                          ? ', em ordem decrescente; clique para a ordem padrão'
                          : ', clique para ordenar'
                }}
            </span>
        </button>
        <slot v-else />
    </th>
</template>
