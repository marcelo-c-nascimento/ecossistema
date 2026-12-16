<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import type { Paginado } from '@/types/ecossistema';

defineProps<{ pagina: Paginado<unknown> }>();
</script>

<template>
    <nav
        v-if="pagina.last_page > 1 || pagina.total > 0"
        class="flex items-center justify-between gap-3 border-t border-border px-5 py-3 text-sm text-muted-foreground"
        aria-label="Paginação"
    >
        <span
            >{{ pagina.from ?? 0 }}–{{ pagina.to ?? 0 }} de
            {{ pagina.total }}</span
        >
        <div class="flex items-center gap-1">
            <Link
                v-if="pagina.prev_page_url"
                :href="pagina.prev_page_url"
                preserve-scroll
                class="inline-flex size-8 items-center justify-center rounded-md border border-border hover:bg-muted"
                aria-label="Página anterior"
            >
                <ChevronLeft class="size-4" />
            </Link>
            <span class="px-2"
                >{{ pagina.current_page }} / {{ pagina.last_page }}</span
            >
            <Link
                v-if="pagina.next_page_url"
                :href="pagina.next_page_url"
                preserve-scroll
                class="inline-flex size-8 items-center justify-center rounded-md border border-border hover:bg-muted"
                aria-label="Próxima página"
            >
                <ChevronRight class="size-4" />
            </Link>
        </div>
    </nav>
</template>
