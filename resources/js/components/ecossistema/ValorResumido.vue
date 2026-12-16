<script setup lang="ts">
import { ehTermo } from '@/lib/valores';
import type { EspecieDoItem, ValorDoItem } from '@/types/ecossistema';

/** O valor só para ler (listas em linhas, textos longos quebrando linha). */
defineProps<{ especie: EspecieDoItem; valor: ValorDoItem }>();
</script>

<template>
    <span v-if="especie === 'termo'">
        <template v-if="ehTermo(valor) && (valor.singular || valor.plural)"
            >{{ valor.singular }}
            <span class="text-muted-foreground">/</span>
            {{ valor.plural }}</template
        >
        <span v-else class="text-muted-foreground italic">(vazio)</span>
    </span>
    <span v-else-if="especie === 'liga_desliga'">{{
        valor === true ? 'Ligado' : 'Desligado'
    }}</span>
    <template v-else-if="especie === 'lista'">
        <ul
            v-if="Array.isArray(valor) && valor.length"
            class="list-disc space-y-0.5 pl-5"
        >
            <li v-for="(linha, i) in valor" :key="i">{{ linha }}</li>
        </ul>
        <span v-else class="text-muted-foreground italic">(lista vazia)</span>
    </template>
    <span
        v-else-if="typeof valor === 'string' && valor.trim() !== ''"
        class="whitespace-pre-line"
        >{{ valor }}</span
    >
    <span v-else class="text-muted-foreground italic">(vazio)</span>
</template>
