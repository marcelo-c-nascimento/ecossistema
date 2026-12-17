<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { LifeBuoy, Settings } from '@lucide/vue';
import { reactive, watch } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import EstadoVazio from '@/components/base/EstadoVazio.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Button } from '@/components/ui/button';
import { useListaDaTela } from '@/composables/useListaDaTela';
import { classeDaTabela, classeDoSelect, dataEHora } from '@/lib/estilos';
import { cliqueNaLinha } from '@/lib/linhaClicavel';
import { parametrosDaOrdem } from '@/lib/listas';
import type { EstadoDaLista } from '@/lib/listas';
import type { Paginado } from '@/types/ecossistema';

type Chamado = {
    id: number;
    assunto: string;
    empresa: string;
    sistema: string | null;
    aberto_por: string;
    urgencia: string;
    urgencia_rotulo: string;
    status: string;
    status_rotulo: string;
    nao_lido: boolean;
    prazo_estourado: boolean;
    prazo: string | null;
    aberto_em: string;
    ultima_mensagem_em: string | null;
};

type Opcao = { valor: string; rotulo: string };

const props = defineProps<{
    chamados: Paginado<Chamado>;
    lista: EstadoDaLista;
    filtros: Partial<
        Record<'sistema' | 'empresa' | 'status' | 'urgencia', string>
    >;
    sistemas: { id: number; nome: string }[];
    empresas: { id: number; nome: string }[];
    statuses: Opcao[];
    urgencias: Opcao[];
}>();

const lista = useListaDaTela(() => props.lista);

const filtros = reactive({
    sistema: String(props.filtros.sistema ?? ''),
    empresa: String(props.filtros.empresa ?? ''),
    status: props.filtros.status ?? '',
    urgencia: props.filtros.urgencia ?? '',
});

watch(filtros, () => {
    router.get(
        '/servicos/suporte',
        {
            ...Object.fromEntries(
                Object.entries(filtros).filter(([, v]) => v !== ''),
            ),
            ...parametrosDaOrdem(props.lista),
        },
        { preserveState: true, replace: true },
    );
});
</script>

<template>
    <Head title="Suporte" />
    <CabecalhoDaPagina
        sobretitulo="Serviços"
        titulo="Suporte"
        descricao="Os chamados de todas as empresas e sistemas. Em negrito, os não lidos; em vermelho, os com o prazo da primeira resposta estourado."
    >
        <template #acoes>
            <Button variant="outline" as-child>
                <Link
                    href="/servicos/suporte/configuracoes"
                    data-test="configuracoes-do-suporte"
                    ><Settings /> Configurações do Suporte</Link
                >
            </Button>
        </template>
    </CabecalhoDaPagina>

    <CardDeSecao sem-padding>
        <div class="grid gap-3 border-b border-border p-4 md:grid-cols-4">
            <select
                v-model="filtros.sistema"
                :class="classeDoSelect"
                aria-label="Sistema"
                data-test="filtro-sistema"
            >
                <option value="">Todos os sistemas</option>
                <option v-for="s in sistemas" :key="s.id" :value="String(s.id)">
                    {{ s.nome }}
                </option>
            </select>
            <select
                v-model="filtros.empresa"
                :class="classeDoSelect"
                aria-label="Empresa"
                data-test="filtro-empresa"
            >
                <option value="">Todas as empresas</option>
                <option v-for="e in empresas" :key="e.id" :value="String(e.id)">
                    {{ e.nome }}
                </option>
            </select>
            <select
                v-model="filtros.status"
                :class="classeDoSelect"
                aria-label="Status"
                data-test="filtro-status"
            >
                <option value="">Todos os status</option>
                <option v-for="s in statuses" :key="s.valor" :value="s.valor">
                    {{ s.rotulo }}
                </option>
            </select>
            <select
                v-model="filtros.urgencia"
                :class="classeDoSelect"
                aria-label="Urgência"
                data-test="filtro-urgencia"
            >
                <option value="">Todas as urgências</option>
                <option v-for="u in urgencias" :key="u.valor" :value="u.valor">
                    {{ u.rotulo }}
                </option>
            </select>
        </div>
        <div v-if="chamados.data.length" class="overflow-x-auto">
            <table :class="classeDaTabela">
                <thead>
                    <tr>
                        <TituloDaColuna coluna="numero" :lista="lista"
                            >Nº</TituloDaColuna
                        >
                        <TituloDaColuna coluna="aberto_em" :lista="lista"
                            >Data</TituloDaColuna
                        >
                        <TituloDaColuna coluna="assunto" :lista="lista"
                            >Assunto</TituloDaColuna
                        >
                        <TituloDaColuna coluna="empresa" :lista="lista"
                            >Empresa</TituloDaColuna
                        >
                        <TituloDaColuna coluna="sistema" :lista="lista"
                            >Sistema</TituloDaColuna
                        >
                        <TituloDaColuna coluna="urgencia" :lista="lista"
                            >Urgência</TituloDaColuna
                        >
                        <TituloDaColuna coluna="status" :lista="lista"
                            >Status</TituloDaColuna
                        >
                        <th>1ª resposta até</th>
                        <TituloDaColuna coluna="ultima" :lista="lista"
                            >Última mensagem</TituloDaColuna
                        >
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="c in chamados.data"
                        :key="c.id"
                        data-clicavel
                        :class="[
                            c.nao_lido ? 'font-semibold' : '',
                            c.prazo_estourado
                                ? 'bg-destructive/10'
                                : 'hover:bg-muted/50',
                        ]"
                        :data-test="`chamado-${c.id}`"
                        :data-nao-lido="c.nao_lido ? 'sim' : 'nao'"
                        :data-prazo-estourado="
                            c.prazo_estourado ? 'sim' : 'nao'
                        "
                        @click="
                            cliqueNaLinha($event, () =>
                                router.visit(`/servicos/suporte/${c.id}`),
                            )
                        "
                    >
                        <td class="tabular-nums">
                            <span
                                v-if="c.nao_lido"
                                class="mr-1 inline-block size-2 rounded-full bg-primary"
                                title="Não lido"
                            />#{{ c.id }}
                        </td>
                        <td class="whitespace-nowrap tabular-nums">
                            {{ dataEHora(c.aberto_em) }}
                        </td>
                        <td>
                            <Link
                                :href="`/servicos/suporte/${c.id}`"
                                class="text-primary hover:underline"
                                >{{ c.assunto }}</Link
                            >
                            <span
                                class="block text-xs font-normal text-muted-foreground"
                            >
                                {{ c.aberto_por }}
                            </span>
                        </td>
                        <td>{{ c.empresa }}</td>
                        <td>{{ c.sistema ?? '—' }}</td>
                        <td
                            :class="
                                c.urgencia === 'urgente'
                                    ? 'text-destructive'
                                    : ''
                            "
                        >
                            {{ c.urgencia_rotulo }}
                        </td>
                        <td class="whitespace-nowrap">{{ c.status_rotulo }}</td>
                        <td
                            class="whitespace-nowrap tabular-nums"
                            :class="c.prazo_estourado ? 'text-destructive' : ''"
                        >
                            {{ c.prazo ? dataEHora(c.prazo) : 'Respondido' }}
                            <span v-if="c.prazo_estourado"> (estourado)</span>
                        </td>
                        <td class="whitespace-nowrap tabular-nums">
                            {{ dataEHora(c.ultima_mensagem_em) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EstadoVazio
            v-else
            :icone="LifeBuoy"
            titulo="Nenhum chamado"
            descricao="Nenhum chamado com estes filtros."
        />
        <RodapeDaLista
            v-if="chamados.total > 0"
            :pagina="chamados"
            :lista="lista"
        />
    </CardDeSecao>
</template>
