<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import FormularioDoTipo from '@/components/ecossistema/FormularioDoTipo.vue';
</script>

<template>
    <Head title="Novo tipo de empresa" />
    <CabecalhoDaPagina
        sobretitulo="Tipos de empresa"
        titulo="Novo tipo de empresa"
        descricao="Depois de cadastrar, inclua as áreas de atuação e preencha os itens que os sistemas declaram."
    />
    <CardDeSecao><FormularioDoTipo /></CardDeSecao>
</template>
