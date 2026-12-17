<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import AbasDosRegistros from '@/components/ecossistema/AbasDosRegistros.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Badge } from '@/components/ui/badge';
import { useListaDaTela } from '@/composables/useListaDaTela';
import { classeDaTabela, classeDoSelect, dataEHora } from '@/lib/estilos';
import type { EstadoDaLista, PaginaDaLista } from '@/lib/listas';

/**
 * Registros › o sistema (Etapa 3, antes na Plataforma do Encorpus): o que a plataforma do
 * sistema, os comandos e a API do Ecossistema fizeram lá. Somente leitura; a ordem e as páginas
 * vêm do sistema.
 */

type RegistroDoSistema = {
    id: number;
    em: string;
    quem: string;
    origem: string;
    acao: string;
    acao_rotulo: string;
    descricao: string;
    empresa: { identificador: string; nome: string } | null;
    empresaId: number | null;
};

const props = defineProps<{
    sistema: { id: number; nome: string };
    sistemas: { id: number; nome: string }[];
    registros: RegistroDoSistema[];
    pagina: Omit<PaginaDaLista, 'data'>;
    lista: EstadoDaLista;
    empresas: { identificador: string; nome: string }[];
    filtros: { empresa: string | null; chamadas: boolean };
    erro: string | null;
}>();

const lista = useListaDaTela(() => props.lista);

function filtrar(mudanca: Partial<{ empresa: string; chamadas: boolean }>): void {
    const filtros = { ...props.filtros, ...mudanca };
    router.get(
        `/registros/sistemas/${props.sistema.id}`,
        {
            ...(filtros.empresa ? { empresa: filtros.empresa } : {}),
            ...(filtros.chamadas ? { chamadas: 1 } : {}),
        },
        { preserveState: true, replace: true },
    );
}

const origens: Record<string, string> = {
    painel: 'Painel',
    terminal: 'Terminal',
    ecossistema: 'Ecossistema',
};
</script>

<template>
    <Head :title="`Registros · ${sistema.nome}`" />
    <CabecalhoDaPagina
        sobretitulo="Ecossistema MarkCel"
        titulo="Registros"
        :descricao="`O que foi feito em ${sistema.nome} fora das empresas: a plataforma, os comandos e os pedidos do Ecossistema. Somente leitura, guardado em ${sistema.nome}.`"
    />
    <AbasDosRegistros :sistemas="sistemas" :atual="sistema.id" />

    <p
        v-if="erro"
        class="rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm break-words"
    >
        {{ erro }}
    </p>

    <div class="grid gap-3 sm:grid-cols-[minmax(0,20rem)_auto] sm:items-end">
        <Campo rotulo="Empresa" para="filtro-empresa">
            <select
                id="filtro-empresa"
                :value="filtros.empresa ?? ''"
                :class="classeDoSelect"
                @change="
                    filtrar({
                        empresa: ($event.target as HTMLSelectElement).value,
                    })
                "
            >
                <option value="">Todas</option>
                <option
                    v-for="e in empresas"
                    :key="e.identificador"
                    :value="e.identificador"
                >
                    {{ e.nome }}
                </option>
            </select>
        </Campo>
        <label class="inline-flex items-center gap-2 pb-2 text-sm">
            <input
                type="checkbox"
                class="size-4 accent-primary"
                :checked="filtros.chamadas"
                data-test="mostrar-chamadas"
                @change="
                    filtrar({
                        chamadas: ($event.target as HTMLInputElement).checked,
                    })
                "
            />
            Mostrar cada chamada da API do Ecossistema
        </label>
    </div>

    <CardDeSecao sem-padding>
        <table :class="classeDaTabela">
            <thead>
                <tr>
                    <TituloDaColuna coluna="em" :lista="lista"
                        >Quando</TituloDaColuna
                    >
                    <TituloDaColuna coluna="quem" :lista="lista"
                        >Quem</TituloDaColuna
                    >
                    <TituloDaColuna coluna="acao" :lista="lista"
                        >Ação</TituloDaColuna
                    >
                    <th>Empresa</th>
                    <th>O quê</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in registros" :key="r.id">
                    <td class="whitespace-nowrap tabular-nums">
                        {{ dataEHora(r.em) }}
                    </td>
                    <td class="break-words">
                        {{ r.quem }}
                        <Badge
                            v-if="origens[r.origem]"
                            variant="neutral"
                            class="ml-1"
                            >{{ origens[r.origem] }}</Badge
                        >
                    </td>
                    <td class="break-words">{{ r.acao_rotulo }}</td>
                    <td class="break-words">
                        <template v-if="r.empresa">
                            <Link
                                v-if="r.empresaId"
                                :href="`/empresas/${r.empresaId}?aba=sistemas`"
                                class="font-medium hover:text-primary"
                                >{{ r.empresa.nome }}</Link
                            >
                            <span v-else>{{ r.empresa.nome }}</span>
                        </template>
                        <span v-else class="text-muted-foreground">—</span>
                    </td>
                    <td class="min-w-48 break-words">{{ r.descricao }}</td>
                </tr>
                <tr v-if="!registros.length">
                    <td colspan="5" class="text-muted-foreground">
                        Nenhum registro.
                    </td>
                </tr>
            </tbody>
        </table>
        <RodapeDaLista
            v-if="pagina.total > 0"
            :pagina="pagina"
            :lista="lista"
        />
    </CardDeSecao>
</template>
