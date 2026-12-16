<script setup lang="ts">
import { computed } from 'vue';
import { Input } from '@/components/ui/input';
import { classeDoCampo } from '@/lib/estilos';
import { ehTermo } from '@/lib/valores';
import type { EspecieDoItem, ValorDoItem } from '@/types/ecossistema';

/** O campo de um valor, conforme a espécie do item (termo, texto, lista ou liga/desliga). */
defineProps<{
    especie: EspecieDoItem;
    id: string;
}>();

const valor = defineModel<ValorDoItem>({ required: true });

const termo = computed(() =>
    ehTermo(valor.value) ? valor.value : { singular: '', plural: '' },
);

function mudarTermo(parte: 'singular' | 'plural', texto: string): void {
    valor.value = { ...termo.value, [parte]: texto };
}

const linhas = computed({
    get: () => (Array.isArray(valor.value) ? valor.value.join('\n') : ''),
    set: (texto: string) => {
        valor.value = texto.split('\n');
    },
});

const texto = computed({
    get: () => (typeof valor.value === 'string' ? valor.value : ''),
    set: (novo: string) => {
        valor.value = novo;
    },
});

const ligado = computed({
    get: () => valor.value === true,
    set: (novo: boolean) => {
        valor.value = novo;
    },
});

</script>

<template>
    <div v-if="especie === 'termo'" class="grid gap-2 sm:grid-cols-2">
        <label class="grid gap-1 text-xs text-muted-foreground"
            >Singular
            <Input
                :id="`${id}-singular`"
                :model-value="termo.singular"
                maxlength="80"
                @update:model-value="mudarTermo('singular', String($event))"
        /></label>
        <label class="grid gap-1 text-xs text-muted-foreground"
            >Plural
            <Input
                :id="`${id}-plural`"
                :model-value="termo.plural"
                maxlength="80"
                @update:model-value="mudarTermo('plural', String($event))"
        /></label>
    </div>
    <div v-else-if="especie === 'lista'" class="grid gap-1">
        <textarea
            :id="id"
            v-model="linhas"
            rows="5"
            :class="classeDoCampo"
        />
        <p class="text-xs text-muted-foreground">Um item por linha.</p>
    </div>
    <label
        v-else-if="especie === 'liga_desliga'"
        class="inline-flex items-center gap-2 text-sm"
    >
        <input
            :id="id"
            v-model="ligado"
            type="checkbox"
            class="size-4 accent-primary"
        />
        {{ ligado ? 'Ligado' : 'Desligado' }}
    </label>
    <textarea v-else :id="id" v-model="texto" rows="4" :class="classeDoCampo" />
</template>
