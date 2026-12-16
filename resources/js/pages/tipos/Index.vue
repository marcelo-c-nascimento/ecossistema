<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Plus, Shapes } from '@lucide/vue';
import { computed } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import EstadoVazio from '@/components/base/EstadoVazio.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Button } from '@/components/ui/button';
import { useListaNaMemoria } from '@/composables/useListaDaTela';
import { classeDaTabela } from '@/lib/estilos';

const props = defineProps<{
    tipos: {
        id: number;
        nome: string;
        codigo: string;
        descricao: string | null;
        areas: number;
        empresas: number;
        preenchidos: number;
    }[];
}>();

const administrador = computed(
    () => usePage().props.auth.usuario?.administrador,
);

const lista = useListaNaMemoria(() => props.tipos, {
    chave: 'ecossistema:tipos',
    valores: {
        nome: (t) => t.nome,
        areas: (t) => t.areas,
        empresas: (t) => t.empresas,
        preenchidos: (t) => t.preenchidos,
    },
});
</script>

<template>
    <Head title="Tipos de empresa" />
    <CabecalhoDaPagina
        sobretitulo="Ecossistema MarkCel"
        titulo="Tipos de empresa"
        descricao="Cadastro livre: nada fixo no código. Cada tipo tem áreas de atuação e preenche os itens que os sistemas declaram (vocabulário, textos, regras, recursos)."
    >
        <template v-if="administrador" #acoes>
            <Button as-child
                ><Link href="/tipos-de-empresa/novo"
                    ><Plus /> Novo tipo</Link
                ></Button
            >
        </template>
    </CabecalhoDaPagina>
    <CardDeSecao sem-padding>
        <template v-if="tipos.length">
            <table :class="classeDaTabela">
                <thead>
                    <tr>
                        <TituloDaColuna coluna="nome" :lista="lista.controle"
                            >Tipo</TituloDaColuna
                        >
                        <TituloDaColuna coluna="areas" :lista="lista.controle"
                            >Áreas de atuação</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="preenchidos"
                            :lista="lista.controle"
                            >Itens preenchidos</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="empresas"
                            :lista="lista.controle"
                            >Empresas</TituloDaColuna
                        >
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="t in lista.pagina.value.data"
                        :key="t.id"
                        class="hover:bg-muted/50"
                    >
                        <td>
                            <Link
                                :href="`/tipos-de-empresa/${t.id}`"
                                class="font-medium hover:text-primary"
                                >{{ t.nome }}</Link
                            >
                            <span
                                v-if="t.descricao"
                                class="block text-xs text-muted-foreground"
                                >{{ t.descricao }}</span
                            >
                        </td>
                        <td class="tabular-nums">{{ t.areas }}</td>
                        <td class="tabular-nums">{{ t.preenchidos }}</td>
                        <td class="tabular-nums">{{ t.empresas }}</td>
                    </tr>
                </tbody>
            </table>
            <RodapeDaLista
                :pagina="lista.pagina.value"
                :lista="lista.controle"
            />
        </template>
        <EstadoVazio
            v-else
            :icone="Shapes"
            titulo="Nenhum tipo"
            descricao="Cadastre o primeiro tipo de empresa."
        />
    </CardDeSecao>
</template>
