<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import Campo from '@/components/base/Campo.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useListaNaMemoria } from '@/composables/useListaDaTela';
import { classeDaTabela, classeDoSelect, dataEHora } from '@/lib/estilos';

/**
 * Sistemas › o sistema › Perguntas ao assistente (Etapa 3, antes na Plataforma do Encorpus): as
 * perguntas que pedem melhora no manual, lidas de cada empresa ativa. Nunca quem perguntou.
 */

type Pergunta = {
    codigo: string;
    em: string;
    tipo: string;
    pergunta: string | null;
    respondida: boolean | null;
    consultas: string[];
    avaliacao: number | null;
    empresa: { identificador: string; nome: string };
    empresaId: number | null;
};

const props = defineProps<{
    sistema: { id: number; nome: string };
    perguntas: Pergunta[];
    dias: number | null;
    empresas: { identificador: string; nome: string }[];
    filtro: string | null;
    erro: string | null;
}>();

const lista = useListaNaMemoria(() => props.perguntas, {
    chave: `ecossistema:sistema:${props.sistema.id}:assistente`,
    valores: {
        em: (p) => p.em,
        empresa: (p) => p.empresa.nome,
        tipo: (p) => p.tipo,
    },
    opcoes: [25, 50, 100],
});

function filtrar(evento: Event): void {
    const valor = (evento.target as HTMLSelectElement).value;
    router.get(
        `/sistemas/${props.sistema.id}/assistente`,
        valor ? { empresa: valor } : {},
        { preserveState: true, replace: true },
    );
}

function motivo(p: Pergunta): string {
    if (p.avaliacao === -1) {
        return 'Não ajudou';
    }

    return p.respondida === false ? 'Sem resposta' : '—';
}
</script>

<template>
    <Head :title="`Perguntas ao assistente · ${sistema.nome}`" />
    <CabecalhoDaPagina
        :sobretitulo="`Sistemas › ${sistema.nome}`"
        titulo="Perguntas ao assistente"
        :descricao="`As perguntas de ajuda que o assistente de ${sistema.nome} não soube responder e as respostas marcadas com &quot;não ajudou&quot;${dias ? `, dos últimos ${dias} dias` : ''}: o que melhorar no manual. A pergunta de ajuda vem com o texto; a que usou a agenda, só a consulta. Nunca quem perguntou.`"
    >
        <template #acoes>
            <Button as-child variant="outline">
                <Link :href="`/sistemas/${sistema.id}`"
                    ><ArrowLeft /> {{ sistema.nome }}</Link
                >
            </Button>
        </template>
    </CabecalhoDaPagina>

    <p
        v-if="erro"
        class="rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm break-words"
    >
        {{ erro }}
    </p>

    <div class="max-w-sm">
        <Campo rotulo="Empresa" para="filtro-empresa">
            <select
                id="filtro-empresa"
                :value="filtro ?? ''"
                :class="classeDoSelect"
                @change="filtrar"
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
    </div>

    <CardDeSecao sem-padding>
        <table :class="classeDaTabela">
            <thead>
                <tr>
                    <TituloDaColuna coluna="em" :lista="lista.controle"
                        >Quando</TituloDaColuna
                    >
                    <TituloDaColuna coluna="empresa" :lista="lista.controle"
                        >Empresa</TituloDaColuna
                    >
                    <TituloDaColuna coluna="tipo" :lista="lista.controle"
                        >Tipo</TituloDaColuna
                    >
                    <th>Pergunta ou consulta</th>
                    <th>Por quê</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="p in lista.pagina.value.data"
                    :key="`${p.empresa.identificador}-${p.codigo}`"
                >
                    <td class="whitespace-nowrap tabular-nums">
                        {{ dataEHora(p.em) }}
                    </td>
                    <td class="break-words">
                        <Link
                            v-if="p.empresaId"
                            :href="`/empresas/${p.empresaId}?aba=sistemas`"
                            class="font-medium hover:text-primary"
                            >{{ p.empresa.nome }}</Link
                        >
                        <span v-else>{{ p.empresa.nome }}</span>
                    </td>
                    <td>
                        <Badge variant="neutral">{{
                            p.tipo === 'ajuda' ? 'Ajuda' : 'Agenda'
                        }}</Badge>
                    </td>
                    <td class="min-w-48 break-words">
                        {{ p.pergunta ?? p.consultas.join(', ') }}
                    </td>
                    <td class="whitespace-nowrap">{{ motivo(p) }}</td>
                </tr>
                <tr v-if="!perguntas.length">
                    <td colspan="5" class="text-muted-foreground">
                        Nenhuma pergunta para melhorar o manual.
                    </td>
                </tr>
            </tbody>
        </table>
        <RodapeDaLista
            v-if="perguntas.length"
            :pagina="lista.pagina.value"
            :lista="lista.controle"
        />
    </CardDeSecao>
</template>
