<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Copy } from '@lucide/vue';
import { computed } from 'vue';
import { toast } from 'vue-sonner';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Button } from '@/components/ui/button';
import { useListaNaMemoria } from '@/composables/useListaDaTela';
import { mostrarParaCopiar } from '@/lib/confirmar';
import { classeDaTabela, dataEHora } from '@/lib/estilos';

type DadosDoNumero = {
    numero: {
        id: number;
        nome: string;
        telefone: string | null;
        unidade: string | null;
        driver: string;
        ativo: boolean;
        conectado: boolean | null;
        situacao_detalhe: string | null;
        situacao_da_sessao: string | null;
        verificado_em: string | null;
        desconectado_desde: string | null;
        excluido_em: string | null;
        webhook: string;
        modo: 'teste' | 'producao';
        celular_de_teste: string | null;
        sessao_externa: boolean;
        sessao_configurada: string | null;
        sessao_recebida: string | null;
        sessao_recebida_em: string | null;
        provedor: string;
        host_do_provedor: string | null;
    };
    recebimentos: {
        id: number;
        quando: string;
        eventos: { tipo?: string }[] | null;
        resultado: string | null;
    }[];
};

/**
 * Empresas › a empresa › Sistemas › Painel do Conectus › Números › um número: espelho somente
 * leitura (a situação, o modo da linha, o webhook e os últimos recebimentos). A empresa cuida do
 * número em Conectus › Configurações › Números de WhatsApp.
 */
const props = defineProps<{
    empresa: { id: number; nome: string };
    contratacao: { id: number; identificador: string | null; sistema: string };
    base: string;
    dados: DadosDoNumero;
}>();

const numero = computed(() => props.dados.numero);
const recebimentos = computed(() => props.dados.recebimentos);

const listaDeRecebimentos = useListaNaMemoria(() => props.dados.recebimentos, {
    chave: 'ecossistema:conectus:recebimentos',
    valores: {
        quando: (r) => r.quando,
        eventos: (r) => r.eventos?.map((e) => e.tipo ?? '?').join(', ') ?? null,
        resultado: (r) => r.resultado,
    },
});

async function copiar(texto: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(texto);
        toast.success('Copiado.');
    } catch {
        await mostrarParaCopiar(texto);
    }
}

const situacao = (): string =>
    props.dados.numero.conectado === null
        ? 'Nunca verificado'
        : props.dados.numero.conectado
          ? 'Conectado'
          : 'Sem conexão';
</script>

<template>
    <Head :title="numero.nome" />

    <CabecalhoDaPagina
        :sobretitulo="`Empresas › ${empresa.nome} › Painel do ${contratacao.sistema} › Números`"
        :titulo="numero.nome"
        descricao="Espelho somente leitura. A empresa cuida do número em Conectus › Configurações › Números de WhatsApp."
    >
        <template #acoes>
            <Button variant="outline" as-child>
                <Link :href="`${base}?aba=numeros`"><ArrowLeft /> Números</Link>
            </Button>
        </template>
    </CabecalhoDaPagina>

    <CardDeSecao titulo="Situação">
        <dl class="grid gap-x-6 gap-y-3 text-sm md:grid-cols-2">
            <div>
                <dt class="text-muted-foreground">Unidade</dt>
                <dd>{{ numero.unidade ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Telefone</dt>
                <dd>{{ numero.telefone ?? 'Sem telefone' }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Modo da linha</dt>
                <dd data-test="modo-da-linha">
                    <template v-if="numero.modo === 'producao'"
                        >Produção</template
                    >
                    <template v-else-if="numero.celular_de_teste"
                        >Teste · tudo sai para
                        {{ numero.celular_de_teste }}</template
                    >
                    <template v-else
                        >Teste sem celular · nada sai nem entra</template
                    >
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Conexão</dt>
                <dd>
                    {{ situacao() }}
                    <span
                        v-if="numero.verificado_em"
                        class="text-muted-foreground"
                    >
                        ({{ dataEHora(numero.verificado_em) }})</span
                    >
                    <span
                        v-if="numero.situacao_detalhe"
                        class="block text-xs text-muted-foreground"
                        >{{ numero.situacao_detalhe }}</span
                    >
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Provedor</dt>
                <dd data-test="provedor-do-numero">
                    {{ numero.driver }} ({{ numero.provedor
                    }}<template v-if="numero.host_do_provedor"
                        >, {{ numero.host_do_provedor }}</template
                    >)
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Sessão</dt>
                <dd>
                    {{ numero.sessao_configurada ?? '—' }}
                    <span
                        v-if="numero.sessao_externa"
                        class="block text-xs text-muted-foreground"
                        >Gerenciada pelo painel do provedor</span
                    >
                    <span
                        v-if="numero.sessao_recebida"
                        class="block text-xs text-muted-foreground"
                        data-test="sessao-dos-avisos"
                        >Último aviso da sessão
                        {{ numero.sessao_recebida }}
                        <template v-if="numero.sessao_recebida_em"
                            >({{
                                dataEHora(numero.sessao_recebida_em)
                            }})</template
                        ></span
                    >
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Situação</dt>
                <dd>
                    <template v-if="numero.excluido_em"
                        >Excluído pela empresa em
                        {{ dataEHora(numero.excluido_em) }}</template
                    >
                    <template v-else>{{
                        numero.ativo ? 'Ativo' : 'Inativo'
                    }}</template>
                </dd>
            </div>
        </dl>
        <div class="mt-4 flex items-center gap-2">
            <code
                class="flex-1 truncate rounded bg-muted px-2 py-1 text-xs"
                data-test="webhook"
                >{{ numero.webhook }}</code
            >
            <Button
                size="icon-sm"
                variant="outline"
                aria-label="Copiar webhook"
                @click="copiar(numero.webhook)"
                ><Copy
            /></Button>
        </div>
    </CardDeSecao>

    <CardDeSecao
        titulo="Últimos recebimentos"
        descricao="Os 15 webhooks mais recentes deste número."
        sem-padding
    >
        <div class="overflow-x-auto">
            <table :class="classeDaTabela">
                <thead>
                    <tr>
                        <TituloDaColuna
                            coluna="quando"
                            :lista="listaDeRecebimentos.controle"
                            >Quando</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="eventos"
                            :lista="listaDeRecebimentos.controle"
                            >Eventos</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="resultado"
                            :lista="listaDeRecebimentos.controle"
                            >Resultado</TituloDaColuna
                        >
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="r in listaDeRecebimentos.pagina.value.data"
                        :key="r.id"
                        data-test="recebimento"
                    >
                        <td class="whitespace-nowrap">
                            {{ dataEHora(r.quando) }}
                        </td>
                        <td>
                            {{
                                r.eventos
                                    ?.map((e) => e.tipo ?? '?')
                                    .join(', ') || '—'
                            }}
                        </td>
                        <td
                            class="max-w-md truncate font-mono text-xs"
                            data-test="resultado-recebimento"
                        >
                            {{ r.resultado ?? '—' }}
                        </td>
                    </tr>
                    <tr v-if="recebimentos.length === 0">
                        <td colspan="3" class="text-muted-foreground">
                            Nenhum recebimento ainda.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <RodapeDaLista
            v-if="recebimentos.length > 0"
            :pagina="listaDeRecebimentos.pagina.value"
            :lista="listaDeRecebimentos.controle"
        />
    </CardDeSecao>
</template>
