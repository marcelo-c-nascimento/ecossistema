<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Pencil,
    Plus,
    RefreshCw,
    SlidersHorizontal,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import { criarBarraUnica } from '@/components/base/barraUnica';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import ConexaoDoSistema from '@/components/ecossistema/ConexaoDoSistema.vue';
import type { ModuloDoSistema } from '@/components/ecossistema/FormularioDoModulo.vue';
import FormularioDoModulo from '@/components/ecossistema/FormularioDoModulo.vue';
import FormularioDoSistema from '@/components/ecossistema/FormularioDoSistema.vue';
import PlataformaNoSistema from '@/components/ecossistema/PlataformaNoSistema.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useListaNaMemoria } from '@/composables/useListaDaTela';
import { confirmar } from '@/lib/confirmar';
import { classeDaTabela } from '@/lib/estilos';

type EmpresaQueTem = {
    id: number;
    contratacao: number;
    nome: string;
    codigo: string;
    identificador: string | null;
    situacaoDaEmpresa: string;
    como: string;
    ligado: boolean;
    ativacao: string;
    ativacaoRotulo: string;
    demonstracao: boolean;
};

const props = defineProps<{
    sistema: {
        id: number;
        nome: string;
        codigo: string;
        descricao: string | null;
        e_sistema: boolean;
        e_subsistema: boolean;
        e_servico: boolean;
        soServico: boolean;
        endereco_da_api: string | null;
        temSegredo: boolean;
        pede_administrador: boolean;
        estado: {
            versao: string | null;
            servicos: string[];
            subsistemas: string[];
            caracteristicas: Record<string, unknown>;
        } | null;
        estadoLidoEm: string | null;
        /** O painel do Conectus (as telas que eram do Painel MarkCel). */
        painel: string | null;
        papeis: string[];
        liga_em: number[];
        ligaEmNomes: string[];
        podemLigarAqui: { id: number; nome: string; papeis: string[] }[];
    };
    opcoesDeOndeLigar: { id: number; nome: string }[];
    modulos: ModuloDoSistema[];
    empresas: EmpresaQueTem[];
}>();

const pagina = usePage();
const administrador = computed(
    () => !!pagina.props.auth.usuario?.administrador,
);
/** Uma barra só na ficha: a conexão, o módulo aberto e os dados. */
const barra = criarBarraUnica();
const novoModulo = ref(false);
const editando = ref<number | null>(null);
const atualizando = ref(false);

const lista = useListaNaMemoria(() => props.empresas, {
    chave: `ecossistema:sistema:${props.sistema.id}:empresas`,
    valores: {
        nome: (e) => e.nome,
        codigo: (e) => e.codigo,
        identificador: (e) => e.identificador ?? '',
        como: (e) => e.como,
        ativacao: (e) => e.ativacaoRotulo,
    },
});

const corDaAtivacao = (situacao: string) =>
    (
        {
            ativada: 'success',
            antiga: 'neutral',
            em_andamento: 'soft',
            falhou: 'danger',
        } as Record<string, 'success' | 'neutral' | 'soft' | 'danger'>
    )[situacao] ?? 'secondary';

function atualizarDoSistema(): void {
    atualizando.value = true;
    router.post(
        `/sistemas/${props.sistema.id}/modulos/atualizar`,
        {},
        { preserveScroll: true, onFinish: () => (atualizando.value = false) },
    );
}

async function excluirModulo(modulo: ModuloDoSistema): Promise<void> {
    const ok = await confirmar({
        titulo: `Excluir o módulo «${modulo.nome}»?`,
        descricao: modulo.desligadoEm
            ? `Ele está desligado em ${modulo.desligadoEm} empresa(s); nas outras ${props.empresas.length - modulo.desligadoEm} está ligado. Sai do Ecossistema; o sistema continua com ele até deixar de informar.`
            : `Está em uso nas ${props.empresas.length} empresa(s) que têm ${props.sistema.nome}. Sai do Ecossistema; o sistema continua com ele até deixar de informar.`,
        confirmar: 'Excluir',
        perigo: true,
    });

    if (ok) {
        router.delete(`/sistemas/${props.sistema.id}/modulos/${modulo.id}`, {
            preserveScroll: true,
        });
    }
}

async function excluir(): Promise<void> {
    const ok = await confirmar({
        titulo: `Excluir ${props.sistema.nome}?`,
        descricao:
            'Só dá para excluir sem nenhuma empresa. Os módulos saem junto.',
        confirmar: 'Excluir',
        perigo: true,
    });

    if (ok) {
        router.delete(`/sistemas/${props.sistema.id}`);
    }
}
</script>

<template>
    <Head :title="sistema.nome" />
    <CabecalhoDaPagina
        sobretitulo="Sistemas"
        :titulo="sistema.nome"
        :descricao="sistema.descricao ?? undefined"
    >
        <template #acoes>
            <span class="flex flex-wrap gap-1">
                <Badge v-for="p in sistema.papeis" :key="p" variant="soft">{{
                    p
                }}</Badge>
            </span>
            <Button v-if="sistema.painel" as-child data-test="painel-do-sistema"
                ><Link :href="sistema.painel"
                    ><SlidersHorizontal /> Painel do {{ sistema.nome }}</Link
                ></Button
            >
            <Button
                v-if="administrador"
                variant="outline"
                data-test="excluir-sistema"
                @click="excluir"
                ><Trash2 /> Excluir</Button
            >
        </template>
    </CabecalhoDaPagina>
    <InputError :message="pagina.props.errors?.sistema as string | undefined" />

    <CardDeSecao
        titulo="Empresas que têm"
        descricao="Para ligar, ativar ou desligar, abra a empresa (Empresas › a empresa › Sistemas)."
        sem-padding
    >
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
                        <TituloDaColuna
                            coluna="identificador"
                            :lista="lista.controle"
                            >Identificador</TituloDaColuna
                        >
                        <TituloDaColuna coluna="como" :lista="lista.controle"
                            >Como</TituloDaColuna
                        >
                        <TituloDaColuna
                            coluna="ativacao"
                            :lista="lista.controle"
                            >Ativação</TituloDaColuna
                        >
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="e in lista.pagina.value.data"
                        :key="e.contratacao"
                        class="hover:bg-muted/50"
                    >
                        <td>
                            <Link
                                :href="`/empresas/${e.id}?aba=sistemas`"
                                class="font-medium hover:text-primary"
                                >{{ e.nome }}</Link
                            >
                            <span
                                v-if="e.situacaoDaEmpresa !== 'Ativa'"
                                class="block text-xs text-muted-foreground"
                                >Empresa
                                {{ e.situacaoDaEmpresa.toLowerCase() }}</span
                            >
                        </td>
                        <td class="font-mono tabular-nums">{{ e.codigo }}</td>
                        <td class="font-mono text-xs">
                            {{ e.identificador ?? '—' }}
                        </td>
                        <td>{{ e.como }}</td>
                        <td>
                            <span class="flex flex-wrap gap-1">
                                <Badge :variant="corDaAtivacao(e.ativacao)">{{
                                    e.ativacaoRotulo
                                }}</Badge>
                                <Badge v-if="!e.ligado" variant="secondary"
                                    >Desligado</Badge
                                >
                                <Badge v-if="e.demonstracao" variant="warning"
                                    >Demonstração</Badge
                                >
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
            <RodapeDaLista
                :pagina="lista.pagina.value"
                :lista="lista.controle"
            />
        </template>
        <p v-else class="px-5 py-4 text-sm text-muted-foreground">
            Nenhuma empresa tem {{ sistema.nome }} ainda.
        </p>
    </CardDeSecao>

    <CardDeSecao
        v-if="!sistema.soServico"
        titulo="Conexão com o sistema"
        :descricao="`Por onde o Ecossistema cria, ativa, suspende e exclui as empresas em ${sistema.nome}.`"
    >
        <ConexaoDoSistema
            :key="`${sistema.endereco_da_api}-${sistema.temSegredo}-${sistema.estadoLidoEm}`"
            :sistema="sistema"
            :pode-editar="administrador"
        />
    </CardDeSecao>

    <PlataformaNoSistema
        v-if="sistema.estado && sistema.temSegredo"
        :sistema="sistema"
        :caracteristicas="sistema.estado.caracteristicas"
        :pode-editar="administrador"
    />

    <CardDeSecao
        v-if="!sistema.soServico"
        titulo="Módulos"
        :descricao="`O que ${sistema.nome} tem e a MarkCel liga ou desliga por empresa (todos nascem ligados). &quot;Atualizar do sistema&quot; lê a lista que ${sistema.nome} informa: acrescenta e atualiza, nunca apaga.`"
        sem-padding
    >
        <template v-if="administrador" #acao>
            <Button
                size="sm"
                variant="outline"
                :disabled="atualizando"
                data-test="atualizar-modulos"
                @click="atualizarDoSistema"
                ><RefreshCw /> Atualizar do sistema</Button
            >
            <Button
                size="sm"
                data-test="novo-modulo"
                @click="
                    novoModulo = true;
                    editando = null;
                "
                ><Plus /> Novo módulo</Button
            >
        </template>
        <div v-if="novoModulo" class="border-b border-border p-5">
            <FormularioDoModulo
                :sistema-id="sistema.id"
                @fechar="novoModulo = false"
            />
        </div>
        <table v-if="modulos.length" :class="classeDaTabela">
            <thead>
                <tr>
                    <th>Módulo</th>
                    <th>Chave</th>
                    <th>Desligado em</th>
                    <th v-if="administrador" class="w-px"></th>
                </tr>
            </thead>
            <tbody>
                <template v-for="m in modulos" :key="m.id">
                    <tr :data-test="`modulo-${m.chave}`">
                        <td>
                            <span class="font-medium">{{ m.nome }}</span>
                            <Badge
                                v-if="m.foraDoSistema"
                                variant="warning"
                                class="ml-2"
                                title="A última leitura do sistema não trouxe este módulo."
                                >Fora do sistema</Badge
                            >
                            <span
                                v-if="m.descricao"
                                class="block text-xs text-muted-foreground"
                                >{{ m.descricao }}</span
                            >
                        </td>
                        <td class="font-mono text-xs">
                            {{ m.chave }}
                        </td>
                        <td class="tabular-nums">
                            {{ m.desligadoEm }} empresa(s)
                        </td>
                        <td v-if="administrador">
                            <span class="flex justify-end gap-1">
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    :aria-label="`Editar ${m.nome}`"
                                    @click="
                                        editando = m.id;
                                        novoModulo = false;
                                    "
                                    ><Pencil
                                /></Button>
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    :aria-label="`Excluir ${m.nome}`"
                                    @click="excluirModulo(m)"
                                    ><Trash2
                                /></Button>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="editando === m.id">
                        <td :colspan="administrador ? 4 : 3">
                            <FormularioDoModulo
                                :sistema-id="sistema.id"
                                :modulo="m"
                                @fechar="editando = null"
                            />
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
        <p
            v-else-if="!novoModulo"
            class="px-5 py-4 text-sm text-muted-foreground"
        >
            {{ sistema.nome }} ainda não tem módulos cadastrados.
        </p>
    </CardDeSecao>

    <CardDeSecao
        v-if="sistema.e_sistema"
        titulo="O que pode ser ligado dentro dele"
        descricao="Os subsistemas que informam que podem ser ligados aqui e todos os serviços."
    >
        <ul v-if="sistema.podemLigarAqui.length" class="space-y-1 text-sm">
            <li v-for="s in sistema.podemLigarAqui" :key="s.id">
                <Link :href="`/sistemas/${s.id}`" class="hover:text-primary">{{
                    s.nome
                }}</Link>
                <span v-if="s.papeis.length" class="text-muted-foreground">
                    ({{ s.papeis.join(', ') }})</span
                >
            </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">Nada ainda.</p>
    </CardDeSecao>

    <CardDeSecao titulo="Dados">
        <FormularioDoSistema
            :key="`${sistema.id}-${sistema.liga_em.join('-')}-${sistema.papeis.join('-')}`"
            :sistema="sistema"
            :opcoes-de-onde-ligar="opcoesDeOndeLigar"
            :somente-leitura="!administrador"
        />
    </CardDeSecao>

    <BarraDeAcoes
        v-if="barra.temPartes.value"
        registro="sistema"
        :alterado="barra.alterado.value"
        :processando="barra.processando.value"
        enviar="clique"
        @salvar="barra.salvar"
        @descartar="barra.descartar"
    />
</template>
