<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Building2, Plus, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import EstadoVazio from '@/components/base/EstadoVazio.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListaNaMemoria } from '@/composables/useListaDaTela';
import { classeDaTabela } from '@/lib/estilos';

type Linha = {
    id: number;
    nome: string;
    codigo: string;
    cidade: string | null;
    grupo: string | null;
    situacao: 'ativa' | 'suspensa';
    sistemas: {
        nome: string;
        ligado: boolean;
        situacao: string;
        situacaoRotulo: string;
        demonstracao: boolean;
    }[];
};

const props = defineProps<{ empresas: Linha[] }>();

const administrador = computed(
    () => usePage().props.auth.usuario?.administrador,
);
const busca = ref('');

const filtradas = computed(() => {
    const termo = busca.value.trim().toLowerCase();

    return termo
        ? props.empresas.filter((e) =>
              `${e.nome} ${e.codigo} ${e.cidade ?? ''} ${e.grupo ?? ''}`
                  .toLowerCase()
                  .includes(termo),
          )
        : props.empresas;
});

const lista = useListaNaMemoria(() => filtradas.value, {
    chave: 'ecossistema:empresas',
    valores: {
        nome: (e) => e.nome,
        codigo: (e) => e.codigo,
        cidade: (e) => e.cidade ?? '',
        grupo: (e) => e.grupo ?? '',
        situacao: (e) => e.situacao,
    },
});
</script>

<template>
    <Head title="Empresas" />
    <CabecalhoDaPagina
        sobretitulo="Ecossistema MarkCel"
        titulo="Empresas"
        descricao="As empresas clientes da MarkCel. Abra uma empresa para ver e ligar os sistemas, subsistemas e serviços dela."
    >
        <template v-if="administrador" #acoes>
            <Button as-child
                ><Link href="/empresas/nova"
                    ><Plus /> Nova empresa</Link
                ></Button
            >
        </template>
    </CabecalhoDaPagina>
    <div class="relative max-w-sm">
        <Search
            class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
        />
        <Input
            v-model="busca"
            class="pl-9"
            placeholder="Procurar (nome, código, cidade ou grupo)"
            aria-label="Procurar empresa"
        />
    </div>
    <CardDeSecao sem-padding>
        <template v-if="empresas.length">
            <table :class="classeDaTabela">
                <thead>
                    <tr>
                        <TituloDaColuna coluna="nome" :lista="lista.controle"
                            >Empresa</TituloDaColuna
                        >
                        <TituloDaColuna coluna="codigo" :lista="lista.controle"
                            >Código</TituloDaColuna
                        >
                        <TituloDaColuna coluna="cidade" :lista="lista.controle"
                            >Cidade</TituloDaColuna
                        >
                        <th>Sistemas</th>
                        <TituloDaColuna coluna="grupo" :lista="lista.controle"
                            >Grupo</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="situacao"
                            :lista="lista.controle"
                            >Situação</TituloDaColuna
                        >
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="e in lista.pagina.value.data"
                        :key="e.id"
                        class="hover:bg-muted/50"
                    >
                        <td>
                            <Link
                                :href="`/empresas/${e.id}`"
                                class="font-medium hover:text-primary"
                                >{{ e.nome }}</Link
                            >
                        </td>
                        <td class="font-mono tabular-nums">{{ e.codigo }}</td>
                        <td>{{ e.cidade ?? '—' }}</td>
                        <td>
                            <span class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="s in e.sistemas"
                                    :key="s.nome"
                                    :variant="
                                        !s.ligado
                                            ? 'secondary'
                                            : s.situacao === 'ativada'
                                              ? 'success'
                                              : 'soft'
                                    "
                                    :title="s.situacaoRotulo"
                                    >{{ s.nome
                                    }}{{
                                        !s.ligado
                                            ? ' · desligado'
                                            : s.situacao === 'ativada'
                                              ? ''
                                              : ` · ${s.situacaoRotulo.toLowerCase()}`
                                    }}{{
                                        s.demonstracao ? ' · demonstração' : ''
                                    }}</Badge
                                >
                                <span
                                    v-if="!e.sistemas.length"
                                    class="text-muted-foreground"
                                    >—</span
                                >
                            </span>
                        </td>
                        <td>{{ e.grupo ?? '—' }}</td>
                        <td>
                            <Badge
                                :variant="
                                    e.situacao === 'ativa'
                                        ? 'success'
                                        : 'warning'
                                "
                                >{{
                                    e.situacao === 'ativa'
                                        ? 'Ativa'
                                        : 'Suspensa'
                                }}</Badge
                            >
                        </td>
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
            :icone="Building2"
            titulo="Nenhuma empresa"
            descricao="Cadastre a primeira empresa (Nova empresa)."
        />
    </CardDeSecao>
</template>
