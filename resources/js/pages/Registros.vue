<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { ref } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import AbasDosRegistros from '@/components/ecossistema/AbasDosRegistros.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Input } from '@/components/ui/input';
import { useListaDaTela } from '@/composables/useListaDaTela';
import { classeDaTabela, dataEHora } from '@/lib/estilos';
import type { EstadoDaLista } from '@/lib/listas';
import type { Paginado, Registro } from '@/types/ecossistema';

const props = defineProps<{
    registros: Paginado<Registro>;
    lista: EstadoDaLista;
    busca: string;
    sistemas?: { id: number; nome: string }[];
}>();

const lista = useListaDaTela(() => props.lista);
const texto = ref(props.busca);

function buscar(): void {
    router.get(
        '/registros',
        texto.value.trim() ? { busca: texto.value.trim() } : {},
        { preserveState: true, replace: true },
    );
}
</script>

<template>
    <Head title="Registros" />
    <CabecalhoDaPagina
        sobretitulo="Ecossistema MarkCel"
        titulo="Registros"
        descricao="Toda ação feita no Ecossistema, nas telas e pelos comandos: quem, quando e o quê. Somente leitura (nem o banco aceita alterar)."
    />
    <AbasDosRegistros :sistemas="sistemas ?? []" :atual="null" />
    <form class="relative max-w-md" @submit.prevent="buscar">
        <Search
            class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
        />
        <Input
            v-model="texto"
            class="pl-9"
            placeholder="Procurar (quem, o quê ou a ação) e Enter"
            aria-label="Procurar nos registros"
        />
    </form>
    <CardDeSecao sem-padding>
        <div class="overflow-x-auto">
            <table :class="classeDaTabela">
                <thead>
                    <tr>
                        <TituloDaColuna coluna="quando" :lista="lista"
                            >Quando</TituloDaColuna
                        >
                        <TituloDaColuna coluna="quem" :lista="lista"
                            >Quem</TituloDaColuna
                        >
                        <th>O quê</th>
                        <TituloDaColuna coluna="acao" :lista="lista"
                            >Ação</TituloDaColuna
                        >
                        <TituloDaColuna coluna="ip" :lista="lista"
                            >IP</TituloDaColuna
                        >
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in registros.data" :key="r.id">
                        <td class="whitespace-nowrap tabular-nums">
                            {{ dataEHora(r.quando) }}
                        </td>
                        <td class="whitespace-nowrap">{{ r.autor }}</td>
                        <td class="min-w-64">{{ r.descricao }}</td>
                        <td class="font-mono text-xs text-muted-foreground">
                            {{ r.acao }}
                        </td>
                        <td class="text-xs">{{ r.ip }}</td>
                    </tr>
                    <tr v-if="!registros.data.length">
                        <td colspan="5" class="text-muted-foreground">
                            Nenhum registro.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <RodapeDaLista
            v-if="registros.total > 0"
            :pagina="registros"
            :lista="lista"
        />
    </CardDeSecao>
</template>
