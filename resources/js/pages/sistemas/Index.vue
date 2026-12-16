<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Boxes, Plus } from '@lucide/vue';
import { computed } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import EstadoVazio from '@/components/base/EstadoVazio.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useListaNaMemoria } from '@/composables/useListaDaTela';
import { classeDaTabela } from '@/lib/estilos';

const props = defineProps<{
    sistemas: {
        id: number;
        nome: string;
        codigo: string;
        papeis: string[];
        ligaEm: string[];
        modulos: number;
        temApi: boolean;
        empresas: number;
    }[];
}>();

const administrador = computed(
    () => usePage().props.auth.usuario?.administrador,
);

const lista = useListaNaMemoria(() => props.sistemas, {
    chave: 'ecossistema:sistemas',
    valores: {
        nome: (s) => s.nome,
        papeis: (s) => s.papeis.join(', '),
        modulos: (s) => s.modulos,
        api: (s) => (s.temApi ? 1 : 0),
        empresas: (s) => s.empresas,
    },
});
</script>

<template>
    <Head title="Sistemas" />
    <CabecalhoDaPagina
        sobretitulo="Ecossistema MarkCel"
        titulo="Sistemas"
        descricao="O cadastro único de sistemas, subsistemas e serviços da MarkCel. Abra um item para ver as empresas que o têm, a conexão com a API e os módulos."
    >
        <template v-if="administrador" #acoes>
            <Button as-child
                ><Link href="/sistemas/novo"
                    ><Plus /> Novo sistema</Link
                ></Button
            >
        </template>
    </CabecalhoDaPagina>
    <CardDeSecao sem-padding>
        <template v-if="sistemas.length">
            <table :class="classeDaTabela">
                <thead>
                    <tr>
                        <TituloDaColuna coluna="nome" :lista="lista.controle"
                            >Nome</TituloDaColuna
                        >
                        <TituloDaColuna coluna="papeis" :lista="lista.controle"
                            >Marcado como</TituloDaColuna
                        >
                        <th>Pode ser ligado em</th>
                        <TituloDaColuna coluna="modulos" :lista="lista.controle"
                            >Módulos</TituloDaColuna
                        >
                        <TituloDaColuna coluna="api" :lista="lista.controle"
                            >API</TituloDaColuna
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
                        v-for="s in lista.pagina.value.data"
                        :key="s.id"
                        class="hover:bg-muted/50"
                    >
                        <td>
                            <Link
                                :href="`/sistemas/${s.id}`"
                                class="font-medium hover:text-primary"
                                >{{ s.nome }}</Link
                            >
                            <span
                                class="block font-mono text-xs text-muted-foreground"
                                >{{ s.codigo }}</span
                            >
                        </td>
                        <td>
                            <span class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="p in s.papeis"
                                    :key="p"
                                    variant="soft"
                                    >{{ p }}</Badge
                                >
                            </span>
                        </td>
                        <td class="text-muted-foreground">
                            {{ s.ligaEm.length ? s.ligaEm.join(', ') : '—' }}
                        </td>
                        <td class="tabular-nums">{{ s.modulos }}</td>
                        <td>
                            <Badge
                                v-if="
                                    s.papeis.includes('Sistema') ||
                                    s.papeis.includes('Subsistema')
                                "
                                :variant="s.temApi ? 'success' : 'secondary'"
                                >{{
                                    s.temApi ? 'Configurada' : 'Sem conexão'
                                }}</Badge
                            >
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td class="tabular-nums">{{ s.empresas }}</td>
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
            :icone="Boxes"
            titulo="Nenhum sistema"
            descricao="Cadastre o primeiro sistema."
        />
    </CardDeSecao>
</template>
