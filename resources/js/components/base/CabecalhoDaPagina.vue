<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

type Props = {
    titulo: string;
    /** Linha curta acima do título (seção ou data). */
    sobretitulo?: string;
    descricao?: string;
    class?: HTMLAttributes['class'];
};

const props = defineProps<Props>();
</script>

<template>
    <header
        :class="
            cn(
                'flex flex-col gap-4 md:flex-row md:items-end md:justify-between',
                props.class,
            )
        "
    >
        <div class="min-w-0 space-y-1.5" data-guia="cabecalho-da-pagina">
            <p
                v-if="sobretitulo"
                class="text-[11px] font-semibold tracking-[0.14em] text-primary uppercase"
            >
                {{ sobretitulo }}
            </p>
            <h1
                class="text-[28px] break-words leading-tight font-semibold tracking-tight text-foreground md:text-[32px]"
            >
                {{ titulo }}
            </h1>
            <p
                v-if="descricao"
                class="max-w-2xl text-sm leading-relaxed text-muted-foreground"
            >
                {{ descricao }}
            </p>
        </div>
        <!-- As ações não encolhem antes do título (que quebra a linha): os filtros ficam numa linha enquanto cabem. -->
        <div
            v-if="$slots.acoes"
            class="flex flex-wrap items-center gap-2 md:max-w-[65%] md:shrink-0"
            data-guia="acoes-da-pagina"
        >
            <slot name="acoes" />
        </div>
    </header>
</template>
