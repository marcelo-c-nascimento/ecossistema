<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

type Props = {
    titulo?: string;
    descricao?: string;
    /** Sem o padding do corpo (tabelas e listas que vão até a borda). */
    semPadding?: boolean;
    class?: HTMLAttributes['class'];
    classDoCorpo?: HTMLAttributes['class'];
};

const props = defineProps<Props>();
</script>

<template>
    <section
        :class="
            cn(
                'overflow-hidden rounded-lg border border-border bg-card text-card-foreground shadow-xs motion-safe:animate-fade-in-up',
                props.class,
            )
        "
    >
        <header
            v-if="titulo || $slots.acao"
            class="flex flex-wrap items-start justify-between gap-3 border-b border-border px-5 py-4"
        >
            <div class="min-w-0 space-y-0.5">
                <h2
                    v-if="titulo"
                    class="text-[19px] leading-tight font-semibold tracking-tight text-foreground"
                >
                    {{ titulo }}
                </h2>
                <p v-if="descricao" class="text-[13px] text-muted-foreground">
                    {{ descricao }}
                </p>
            </div>
            <div v-if="$slots.acao" class="flex shrink-0 items-center gap-2">
                <slot name="acao" />
            </div>
        </header>
        <!-- Nada passa da largura do cartão: a tabela quebra o texto nas colunas (sem rolagem). -->
        <div
            :class="
                cn(
                    'min-w-0',
                    !semPadding && 'p-5',
                    props.classDoCorpo,
                )
            "
        >
            <slot />
        </div>
    </section>
</template>
