<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import FormularioDoSistema from '@/components/ecossistema/FormularioDoSistema.vue';

defineProps<{ opcoesDeOndeLigar: { id: number; nome: string }[] }>();
</script>

<template>
    <Head title="Novo sistema" />
    <CabecalhoDaPagina
        sobretitulo="Sistemas"
        titulo="Novo sistema"
        descricao="Um sistema, subsistema ou serviço da MarkCel. Depois de cadastrar, declare os itens configuráveis dele."
    />
    <CardDeSecao>
        <FormularioDoSistema :opcoes-de-onde-ligar="opcoesDeOndeLigar" />
    </CardDeSecao>
</template>
