<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CircleAlert, RotateCcw } from '@lucide/vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import { Button } from '@/components/ui/button';

/**
 * Uma tela que lê do Conectus (Suporte, Enfeites, o painel do Conectus) quando ele não respondeu:
 * o motivo e o "Tentar de novo". Nada é mostrado pela metade.
 */
defineProps<{ titulo: string; erro: string }>();
</script>

<template>
    <Head :title="titulo" />
    <CabecalhoDaPagina :titulo="titulo" />
    <div
        class="flex gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm"
        data-test="sem-resposta-do-conectus"
    >
        <CircleAlert class="mt-0.5 size-5 shrink-0 text-destructive" />
        <div class="min-w-0 space-y-2">
            <p class="font-semibold">Não deu para ler os dados do Conectus.</p>
            <p class="break-words">{{ erro }}</p>
            <Button size="sm" variant="outline" @click="router.reload()"
                ><RotateCcw /> Tentar de novo</Button
            >
        </div>
    </div>
</template>
