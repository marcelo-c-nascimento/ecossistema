<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import FormularioDaEmpresa from '@/components/ecossistema/FormularioDaEmpresa.vue';

defineProps<{ grupos: string[]; proximoCodigo: string }>();
</script>

<template>
    <Head title="Nova empresa" />
    <CabecalhoDaPagina
        sobretitulo="Empresas"
        titulo="Nova empresa"
        descricao="Uma empresa cliente da MarkCel. O código é gerado pelo Ecossistema. Depois de cadastrar, escolha os sistemas dela."
    />
    <CardDeSecao>
        <FormularioDaEmpresa :grupos="grupos" :proximo-codigo="proximoCodigo" />
    </CardDeSecao>
</template>
