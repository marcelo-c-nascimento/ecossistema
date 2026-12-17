<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { cn } from '@/lib/utils';

/**
 * As abas de Registros: os do Ecossistema e, ao lado, os de cada sistema que mostra os dele
 * (Etapa 3: os registros da Plataforma do Encorpus vieram para cá). Some sem nenhum sistema.
 */
defineProps<{
    sistemas: { id: number; nome: string }[];
    /** A aba aberta: o id do sistema, ou null para os do Ecossistema. */
    atual: number | null;
}>();

const classe = (ativa: boolean) =>
    cn(
        '-mb-px border-b-2 px-4 py-2 text-sm whitespace-nowrap',
        ativa
            ? 'border-primary font-semibold text-primary'
            : 'border-transparent text-muted-foreground hover:text-foreground',
    );
</script>

<template>
    <nav
        v-if="sistemas.length"
        class="flex gap-1 overflow-x-auto border-b border-border"
        aria-label="De onde são os registros"
    >
        <Link
            href="/registros"
            :class="classe(atual === null)"
            data-test="aba-registros-ecossistema"
            >Ecossistema</Link
        >
        <Link
            v-for="s in sistemas"
            :key="s.id"
            :href="`/registros/sistemas/${s.id}`"
            :class="classe(atual === s.id)"
            :data-test="`aba-registros-${s.nome}`"
            >{{ s.nome }}</Link
        >
    </nav>
</template>
