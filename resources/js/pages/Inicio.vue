<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Badge } from '@/components/ui/badge';
import { useListaNaMemoria } from '@/composables/useListaDaTela';
import { classeDaTabela, dataEHora } from '@/lib/estilos';
import type { Registro } from '@/types/ecossistema';

type LinhaDoSistema = {
    id: number;
    nome: string;
    papeis: string[];
    temApi: boolean;
    modulos: number;
    empresas: number;
    ativadas: number;
    antigas: number;
    pendentes: number;
};

const props = defineProps<{
    totais: {
        empresasAtivas: number;
        empresasSuspensas: number;
        sistemas: number;
        ativadas: number;
        antigas: number;
        pendentes: number;
        divergencias: number;
        ultimaImportacao: string | null;
    };
    sistemas: LinhaDoSistema[];
    registros: Registro[];
}>();

const lista = useListaNaMemoria(() => props.sistemas, {
    chave: 'ecossistema:inicio:sistemas',
    valores: {
        nome: (s) => s.nome,
        empresas: (s) => s.empresas,
        ativadas: (s) => s.ativadas,
        antigas: (s) => s.antigas,
        pendentes: (s) => s.pendentes,
    },
});

const cartao =
    'rounded-lg border border-border bg-card p-5 hover:border-primary min-w-0';
</script>

<template>
    <Head title="Início" />
    <CabecalhoDaPagina
        sobretitulo="Ecossistema MarkCel"
        titulo="Início"
        descricao="O lugar único de controle dos sistemas da MarkCel: as empresas clientes, o que cada uma tem ligado e ativado, os módulos, a importação e a equipe."
    />

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Link href="/empresas" :class="cartao">
            <p class="text-xs text-muted-foreground uppercase">
                Empresas ativas
            </p>
            <p class="text-3xl font-semibold" data-test="total-empresas">
                {{ totais.empresasAtivas }}
            </p>
            <p
                v-if="totais.empresasSuspensas"
                class="text-xs text-muted-foreground"
            >
                e {{ totais.empresasSuspensas }} suspensa(s)
            </p>
        </Link>
        <Link href="/empresas" :class="cartao">
            <p class="text-xs text-muted-foreground uppercase">
                Ativados pelo Ecossistema
            </p>
            <p class="text-3xl font-semibold" data-test="total-ativadas">
                {{ totais.ativadas }}
            </p>
            <p class="text-xs text-muted-foreground">
                {{ totais.antigas }} ligado(s) do jeito antigo ·
                {{ totais.pendentes }} a ativar
            </p>
        </Link>
        <Link href="/importacao" :class="cartao">
            <p class="text-xs text-muted-foreground uppercase">Importação</p>
            <p class="text-3xl font-semibold">{{ totais.divergencias }}</p>
            <p class="text-xs text-muted-foreground">
                divergência(s) para conferir ·
                {{
                    totais.ultimaImportacao
                        ? `última em ${dataEHora(totais.ultimaImportacao)}`
                        : 'nunca importado'
                }}
            </p>
        </Link>
        <Link href="/sistemas" :class="cartao">
            <p class="text-xs text-muted-foreground uppercase">Sistemas</p>
            <p class="text-3xl font-semibold">{{ totais.sistemas }}</p>
            <p class="text-xs text-muted-foreground">
                sistemas, subsistemas e serviços
            </p>
        </Link>
    </div>

    <CardDeSecao
        titulo="Quem tem cada sistema"
        descricao="Empresas com o item ligado e em que pé está a ativação em cada sistema."
        sem-padding
    >
        <table :class="classeDaTabela">
            <thead>
                <tr>
                    <TituloDaColuna coluna="nome" :lista="lista.controle"
                        >Sistema</TituloDaColuna
                    >
                    <TituloDaColuna coluna="empresas" :lista="lista.controle"
                        >Empresas</TituloDaColuna
                    >
                    <TituloDaColuna coluna="ativadas" :lista="lista.controle"
                        >Ativadas</TituloDaColuna
                    >
                    <TituloDaColuna coluna="antigas" :lista="lista.controle"
                        >Do jeito antigo</TituloDaColuna
                    >
                    <TituloDaColuna coluna="pendentes" :lista="lista.controle"
                        >A ativar</TituloDaColuna
                    >
                    <th>API</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="s in lista.pagina.value.data" :key="s.id">
                    <td class="min-w-40">
                        <Link
                            :href="`/sistemas/${s.id}`"
                            class="font-medium hover:text-primary"
                            >{{ s.nome }}</Link
                        >
                        <span
                            v-if="s.papeis.length"
                            class="block text-xs text-muted-foreground"
                            >{{ s.papeis.join(', ')
                            }}{{
                                s.modulos ? ` · ${s.modulos} módulo(s)` : ''
                            }}</span
                        >
                    </td>
                    <td class="tabular-nums">{{ s.empresas }}</td>
                    <td class="tabular-nums">{{ s.ativadas }}</td>
                    <td class="tabular-nums">{{ s.antigas }}</td>
                    <td class="tabular-nums">{{ s.pendentes }}</td>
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
                </tr>
            </tbody>
        </table>
        <RodapeDaLista :pagina="lista.pagina.value" :lista="lista.controle" />
    </CardDeSecao>

    <CardDeSecao titulo="Últimas ações" sem-padding>
        <template #acao>
            <Link href="/registros" class="text-sm text-primary hover:underline"
                >Ver todos os registros</Link
            >
        </template>
        <table v-if="registros.length" :class="classeDaTabela">
            <tbody>
                <tr v-for="r in registros" :key="r.id">
                    <td class="whitespace-nowrap tabular-nums">
                        {{ dataEHora(r.quando) }}
                    </td>
                    <td class="whitespace-nowrap">{{ r.autor }}</td>
                    <td class="min-w-64">{{ r.descricao }}</td>
                </tr>
            </tbody>
        </table>
        <p v-else class="px-5 py-4 text-sm text-muted-foreground">
            Nenhuma ação ainda.
        </p>
    </CardDeSecao>
</template>
