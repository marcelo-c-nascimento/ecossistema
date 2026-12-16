<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import type { TipoComAreas } from '@/components/ecossistema/FormularioDaEmpresa.vue';
import FormularioDaEmpresa from '@/components/ecossistema/FormularioDaEmpresa.vue';

defineProps<{ tipos: TipoComAreas[]; grupos: string[] }>();
</script>

<template>
    <Head title="Nova empresa" />
    <CabecalhoDaPagina
        sobretitulo="Empresas"
        titulo="Nova empresa"
        descricao="Uma empresa cliente da MarkCel. Depois de cadastrar, escolha os sistemas dela."
    />
    <CardDeSecao>
        <FormularioDaEmpresa :tipos="tipos" :grupos="grupos" />
    </CardDeSecao>
</template>
