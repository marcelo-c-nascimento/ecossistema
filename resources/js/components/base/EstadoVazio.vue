<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

type Props = {
    icone: LucideIcon;
    titulo: string;
    descricao?: string;
    class?: HTMLAttributes['class'];
};

const props = defineProps<Props>();
</script>

<template>
    <div
        :class="
            cn(
                'mx-auto flex max-w-[380px] flex-col items-center gap-3 px-6 py-12 text-center',
                props.class,
            )
        "
    >
        <span
            class="grid size-16 place-items-center rounded-full bg-muted text-muted-foreground motion-safe:animate-scale-in"
        >
            <component
                :is="icone"
                class="size-6"
                :stroke-width="1.5"
                aria-hidden="true"
            />
        </span>
        <h3 class="text-lg font-semibold text-foreground">{{ titulo }}</h3>
        <p
            v-if="descricao"
            class="text-sm leading-relaxed text-muted-foreground"
        >
            {{ descricao }}
        </p>
        <slot />
    </div>
</template>
