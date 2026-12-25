<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, CircleAlert, Plug } from '@lucide/vue';
import { computed } from 'vue';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import EstadoVazio from '@/components/base/EstadoVazio.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListaNaMemoria } from '@/composables/useListaDaTela';
import { classeDaTabela, dataEHora } from '@/lib/estilos';
import { cn } from '@/lib/utils';

/**
 * Sistemas › Conectus › Painel do Conectus: o que é do Conectus inteiro (era do Painel MarkCel).
 * Cada aba lê só o que mostra; os dados ficam no Conectus.
 */
type Aba = 'inicio' | 'provedor' | 'sistemas';

/** No formato da aba genérica Registros › o sistema (GET registros do sistema). */
type Registro = {
    id: number;
    em: string;
    quem: string;
    acao_rotulo: string;
    descricao: string;
    empresa: { identificador: string; nome: string } | null;
};

type DadosDosRegistros = {
    registros: Registro[];
    totais: {
        empresas: number;
        sistemas: number;
        numeros: number;
        usuarios: number;
        avisosComFalha: number;
    };
};

type DadosDoProvedor = {
    provedor: {
        endereco: string | null;
        endereco_do_conectus: string | null;
        chaveConfigurada: boolean;
        alteradoPor: string | null;
        alteradoEm: string | null;
    };
    comProvedorProprio: number;
};

type SistemaLigado = {
    id: number;
    nome: string;
    identificador: string;
    dominios: string[];
    ativo: boolean;
    empresas: number;
    temToken: boolean;
    ultimoUso: string | null;
};

const props = defineProps<{
    sistema: { id: number; nome: string };
    aba: Aba;
    dados: Record<string, unknown> | null;
    erro: string | null;
    /** A aba genérica Registros › Conectus (todos os registros, com ordem e páginas). */
    registros: string;
}>();

const pagina = usePage();
const administrador = computed(
    () => !!pagina.props.auth.usuario?.administrador,
);
const base = computed(() => `/sistemas/${props.sistema.id}/painel`);
const abas: { chave: Aba; rotulo: string }[] = [
    { chave: 'inicio', rotulo: 'Início' },
    { chave: 'provedor', rotulo: 'Provedor do WhatsApp' },
    { chave: 'sistemas', rotulo: 'Sistemas ligados' },
];

const ultimas = computed(() =>
    props.aba === 'inicio' ? (props.dados as DadosDosRegistros | null) : null,
);
const provedor = computed(() =>
    props.aba === 'provedor' ? (props.dados as DadosDoProvedor | null) : null,
);
const sistemasLigados = computed<SistemaLigado[]>(() =>
    props.aba === 'sistemas'
        ? ((props.dados as { sistemas: SistemaLigado[] } | null)?.sistemas ??
          [])
        : [],
);

const listaDosSistemas = useListaNaMemoria(() => sistemasLigados.value, {
    chave: 'ecossistema:conectus:sistemas-ligados',
    valores: {
        nome: (s) => s.nome,
        dominios: (s) => s.dominios.join(', '),
        empresas: (s) => s.empresas,
        token: (s) => s.temToken,
        ultimoUso: (s) => s.ultimoUso,
    },
});

// A chave nunca volta para a tela: em branco, fica a atual.
const formDoProvedor = useForm({
    endereco: provedor.value?.provedor.endereco ?? '',
    chave: '',
    endereco_do_conectus: provedor.value?.provedor.endereco_do_conectus ?? '',
});

// Os textos com endereço ficam aqui: um "http://" solto num atributo do template confunde o vue-tsc.
const AJUDA_DO_ENDERECO = 'WAHA próprio do Sail: http://waha:3000.';
const AJUDA_DO_ENDERECO_DO_CONECTUS =
    'Como o WAHA chega ao webhook do Conectus (WAHA próprio do Sail: http://laravel.test). Em branco, vale o endereço público (túnel) ou o APP_URL, se o WAHA alcançar; o localhost ele não alcança. Ao salvar, o webhook das sessões que já existem é atualizado.';

function salvarProvedor(): void {
    formDoProvedor.put(`${base.value}/provedor`, {
        preserveScroll: true,
        onSuccess: () => {
            formDoProvedor.reset('chave');
            formDoProvedor.defaults();
        },
    });
}

function descartarProvedor(): void {
    formDoProvedor.reset();
    formDoProvedor.clearErrors();
}
</script>

<template>
    <Head :title="`Painel do ${sistema.nome}`" />
    <CabecalhoDaPagina
        :sobretitulo="`Sistemas › ${sistema.nome}`"
        :titulo="`Painel do ${sistema.nome}`"
        descricao="O que vale para o sistema inteiro: o provedor do WhatsApp, os sistemas ligados (domínios, IPs, avisos e credenciais) e as últimas ações (todas em Registros › Conectus). Os dados ficam no sistema; aqui se lê e se manda gravar."
    >
        <template #acoes>
            <Button variant="outline" as-child
                ><Link :href="`/sistemas/${sistema.id}`"
                    ><ArrowLeft /> {{ sistema.nome }}</Link
                ></Button
            >
        </template>
    </CabecalhoDaPagina>

    <nav class="flex flex-wrap gap-1 border-b border-border">
        <Link
            v-for="a in abas"
            :key="a.chave"
            :href="`${base}?aba=${a.chave}`"
            :class="
                cn(
                    '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                    aba === a.chave
                        ? 'border-primary text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground',
                )
            "
            :data-test="`aba-${a.chave}`"
            >{{ a.rotulo }}</Link
        >
    </nav>

    <div
        v-if="erro"
        class="flex gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm"
        data-test="sem-resposta-do-conectus"
    >
        <CircleAlert class="mt-0.5 size-5 shrink-0 text-destructive" />
        <p class="min-w-0 break-words">
            Não deu para ler os dados de {{ sistema.nome }}: {{ erro }}
        </p>
    </div>

    <template v-else-if="aba === 'inicio' && ultimas">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div
                v-for="item in [
                    {
                        rotulo: 'Empresas ativas',
                        valor: ultimas.totais.empresas,
                    },
                    {
                        rotulo: 'Sistemas ligados ativos',
                        valor: ultimas.totais.sistemas,
                    },
                    {
                        rotulo: 'Números de WhatsApp',
                        valor: ultimas.totais.numeros,
                    },
                    {
                        rotulo: 'Usuários (30 dias)',
                        valor: ultimas.totais.usuarios,
                    },
                    {
                        rotulo: 'Avisos com falha',
                        valor: ultimas.totais.avisosComFalha,
                    },
                ]"
                :key="item.rotulo"
                class="min-w-0 rounded-lg border border-border bg-card p-5 shadow-xs"
            >
                <p class="text-[13px] font-medium text-muted-foreground">
                    {{ item.rotulo }}
                </p>
                <p class="mt-2 text-3xl font-semibold tracking-tight">
                    {{ item.valor }}
                </p>
            </div>
        </div>

        <CardDeSecao titulo="Últimas ações" sem-padding>
            <template #acao>
                <Link
                    :href="registros"
                    class="text-sm text-primary"
                    data-test="ver-registros"
                    >Ver todas em Registros</Link
                >
            </template>
            <table :class="classeDaTabela">
                <tbody>
                    <tr v-for="r in ultimas.registros.slice(0, 8)" :key="r.id">
                        <td class="tabular-nums">
                            {{ dataEHora(r.em) }}
                        </td>
                        <td>{{ r.quem }}</td>
                        <td class="break-all">{{ r.acao_rotulo }}</td>
                        <td class="min-w-0 break-words text-muted-foreground">
                            {{ r.empresa?.nome ?? r.descricao }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </CardDeSecao>
    </template>

    <CardDeSecao
        v-else-if="aba === 'provedor' && provedor"
        titulo="WAHA"
        descricao="O WAHA do Conectus. Todo número que a empresa adicionar usa este provedor, com a sessão própria."
    >
        <form
            class="grid gap-4 md:grid-cols-2"
            data-test="form-provedor"
            @submit.prevent="salvarProvedor"
        >
            <fieldset :disabled="!administrador" class="contents">
                <Campo
                    rotulo="Endereço da API"
                    para="provedor_endereco"
                    :erro="formDoProvedor.errors.endereco"
                    :ajuda="AJUDA_DO_ENDERECO"
                >
                    <Input
                        id="provedor_endereco"
                        v-model="formDoProvedor.endereco"
                        autocomplete="off"
                        required
                    />
                </Campo>
                <Campo
                    rotulo="Chave da API (X-Api-Key)"
                    para="provedor_chave"
                    :erro="formDoProvedor.errors.chave"
                    :ajuda="
                        provedor.provedor.chaveConfigurada
                            ? 'Configurada. Em branco, fica a atual.'
                            : 'Ainda não configurada.'
                    "
                >
                    <Input
                        id="provedor_chave"
                        v-model="formDoProvedor.chave"
                        type="password"
                        autocomplete="new-password"
                        :placeholder="
                            provedor.provedor.chaveConfigurada
                                ? 'Configurada'
                                : ''
                        "
                        data-test="provedor-chave"
                    />
                </Campo>
                <Campo
                    rotulo="Endereço do Conectus visto pelo WAHA"
                    para="provedor_endereco_do_conectus"
                    :erro="formDoProvedor.errors.endereco_do_conectus"
                    :ajuda="AJUDA_DO_ENDERECO_DO_CONECTUS"
                    class="md:col-span-2"
                >
                    <Input
                        id="provedor_endereco_do_conectus"
                        v-model="formDoProvedor.endereco_do_conectus"
                        autocomplete="off"
                    />
                </Campo>
                <p
                    v-if="provedor.provedor.alteradoEm"
                    class="text-sm text-muted-foreground md:col-span-2"
                >
                    Alterado por {{ provedor.provedor.alteradoPor ?? '—' }} em
                    {{ dataEHora(provedor.provedor.alteradoEm) }}.
                </p>
                <p
                    v-if="provedor.comProvedorProprio > 0"
                    class="text-sm text-muted-foreground md:col-span-2"
                >
                    {{ provedor.comProvedorProprio }} número(s) de antes
                    continuam com o endereço e a chave próprios.
                </p>
            </fieldset>
            <div v-if="administrador" class="md:col-span-2">
                <BarraDeAcoes
                    registro="provedor do WhatsApp"
                    :alterado="formDoProvedor.isDirty"
                    :processando="formDoProvedor.processing"
                    @descartar="descartarProvedor"
                />
            </div>
        </form>
    </CardDeSecao>

    <CardDeSecao
        v-else-if="aba === 'sistemas'"
        titulo="Sistemas ligados"
        descricao="Os sistemas que abrem o Conectus embutido e chamam a API. Um sistema novo e as credenciais de cada empresa vêm da ativação (Empresas › a empresa › Sistemas)."
        sem-padding
    >
        <template v-if="sistemasLigados.length">
            <table :class="classeDaTabela">
                <thead>
                    <tr>
                        <TituloDaColuna
                            coluna="nome"
                            :lista="listaDosSistemas.controle"
                            >Sistema</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="dominios"
                            :lista="listaDosSistemas.controle"
                            >Domínios</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="empresas"
                            :lista="listaDosSistemas.controle"
                            >Empresas</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="token"
                            :lista="listaDosSistemas.controle"
                            >Token</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="ultimoUso"
                            :lista="listaDosSistemas.controle"
                            >Último uso</TituloDaColuna
                        >
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="s in listaDosSistemas.pagina.value.data"
                        :key="s.id"
                        class="hover:bg-muted/50"
                    >
                        <td>
                            <Link
                                :href="`${base}/sistemas-ligados/${s.id}`"
                                class="font-medium hover:text-primary"
                                >{{ s.nome }}</Link
                            >
                            <span
                                v-if="!s.ativo"
                                class="ml-2 text-xs text-muted-foreground"
                                >(inativo)</span
                            >
                        </td>
                        <td class="text-xs break-all">
                            {{ s.dominios.join(', ') }}
                        </td>
                        <td>{{ s.empresas }}</td>
                        <td>{{ s.temToken ? 'Gerado' : '—' }}</td>
                        <td class="tabular-nums">
                            {{ dataEHora(s.ultimoUso) }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <RodapeDaLista
                :pagina="listaDosSistemas.pagina.value"
                :lista="listaDosSistemas.controle"
            />
        </template>
        <EstadoVazio
            v-else
            :icone="Plug"
            titulo="Nenhum sistema ligado"
            descricao="Os sistemas ligados aparecem aqui depois da primeira ativação."
        />
    </CardDeSecao>
</template>
