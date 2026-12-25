<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plug } from '@lucide/vue';
import { computed } from 'vue';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { classeDaTabela } from '@/lib/estilos';

/**
 * Empresas › a empresa › Sistemas › Painel do Conectus › Unidades e ligações: as unidades (filiais)
 * da empresa no Conectus e, em cada sistema ligado, o identificador de cada unidade, o endereço dos
 * avisos só desta empresa, ativa e principal. Ligar, tirar, o identificador da empresa e as
 * credenciais da ligação são da ativação (Empresas › a empresa › Sistemas). Uma barra só para a
 * aba: "Salvar" grava as unidades e as ligações alteradas e cria a unidade nova, se preenchida.
 */
type Unidade = {
    id: number;
    nome: string;
    codigo: string | null;
    ativa: boolean;
};
type Ligacao = {
    id: number;
    sistema: string;
    sistema_identificador: string;
    id_externo: string;
    url_de_avisos: string | null;
    ativo: boolean;
    principal: boolean;
    gerida_pelo_ecossistema: boolean;
    credencial_propria: boolean;
    dominios: string[];
    unidades: Record<string, string | null>;
};

const props = defineProps<{
    painel: string;
    podeEditar: boolean;
    dados: { unidades: Unidade[]; ligacoes: Ligacao[] };
}>();

const unidades = props.dados.unidades;
const ligacoes = props.dados.ligacoes;

const novaUnidade = useForm({ nome: '', codigo: '', ativa: true });
const formsDeUnidade = Object.fromEntries(
    unidades.map((u) => [
        u.id,
        useForm({ nome: u.nome, codigo: u.codigo ?? '', ativa: u.ativa }),
    ]),
);
const formsDeLigacao = Object.fromEntries(
    ligacoes.map((l) => [
        l.id,
        useForm({
            url_de_avisos: l.url_de_avisos ?? '',
            ativo: l.ativo,
            principal: l.principal,
            unidades: Object.fromEntries(
                unidades.map((u) => [String(u.id), l.unidades[u.id] ?? '']),
            ) as Record<string, string>,
        }),
    ]),
);

type Envio = {
    preserveScroll: boolean;
    only?: string[];
    onSuccess: () => void;
    onFinish: () => void;
};
type Gravacao = {
    form: {
        isDirty: boolean;
        processing: boolean;
        defaults: () => void;
        reset: () => void;
        clearErrors: () => void;
    };
    enviar: (opcoes: Envio) => void;
    /** Depois de gravar (a unidade nova volta a ficar em branco). */
    depois?: () => void;
};

const gravacoes: Gravacao[] = [
    ...unidades.map((u) => ({
        form: formsDeUnidade[u.id],
        enviar: (o: Envio) =>
            formsDeUnidade[u.id].put(`${props.painel}/unidades/${u.id}`, o),
    })),
    ...ligacoes.map((l) => ({
        form: formsDeLigacao[l.id],
        enviar: (o: Envio) =>
            formsDeLigacao[l.id].put(`${props.painel}/ligacoes/${l.id}`, o),
    })),
    {
        form: novaUnidade,
        enviar: (o: Envio) => novaUnidade.post(`${props.painel}/unidades`, o),
        depois: () => novaUnidade.reset(),
    },
];

const alterado = computed(() => gravacoes.some((g) => g.form.isDirty));
const processando = computed(() => gravacoes.some((g) => g.form.processing));

/**
 * Grava uma parte. Antes da última, a resposta não traz os dados de novo (`only`): a aba se monta
 * de novo com os dados que chegam, e as outras alterações ainda não foram gravadas.
 */
function gravar(g: Gravacao, ultima: boolean): Promise<boolean> {
    return new Promise((resolve) => {
        let gravou = false;
        g.enviar({
            preserveScroll: true,
            ...(ultima ? {} : { only: ['erro'] }),
            onSuccess: () => {
                gravou = true;

                if (g.depois) {
                    g.depois();
                } else {
                    g.form.defaults();
                }
            },
            onFinish: () => resolve(gravou),
        });
    });
}

async function salvar(): Promise<void> {
    const alteradas = gravacoes.filter((g) => g.form.isDirty);

    for (const [n, g] of alteradas.entries()) {
        if (!(await gravar(g, n === alteradas.length - 1))) {
            return;
        }
    }
}

function descartar(): void {
    for (const g of gravacoes) {
        g.form.reset();
        g.form.clearErrors();
    }
}
</script>

<template>
    <CardDeSecao
        titulo="Unidades"
        descricao="Unidades ou filiais. Cada uma pode ter o seu número de WhatsApp."
        sem-padding
    >
        <table v-if="unidades.length" :class="classeDaTabela">
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>Código</th>
                    <th>Ativa</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="u in unidades"
                    :key="u.id"
                    :data-test="`unidade-${u.id}`"
                >
                    <td class="min-w-48">
                        <Input
                            v-model="formsDeUnidade[u.id].nome"
                            :aria-label="`Nome de ${u.nome}`"
                            :disabled="!podeEditar"
                        />
                        <p class="text-xs text-destructive">
                            {{ formsDeUnidade[u.id].errors.nome }}
                        </p>
                    </td>
                    <td class="w-40">
                        <Input
                            v-model="formsDeUnidade[u.id].codigo"
                            aria-label="Código"
                            :disabled="!podeEditar"
                        />
                    </td>
                    <td class="w-20">
                        <Checkbox
                            v-model="formsDeUnidade[u.id].ativa"
                            aria-label="Ativa"
                            :disabled="!podeEditar"
                        />
                    </td>
                </tr>
            </tbody>
        </table>
        <p v-else class="px-5 py-4 text-sm text-muted-foreground">
            A empresa ainda não tem unidades no Conectus.
        </p>
        <form
            v-if="podeEditar"
            class="grid gap-3 border-t border-border p-4 sm:grid-cols-[1fr_10rem] sm:items-start"
            @submit.prevent="salvar"
        >
            <Campo
                rotulo="Nova unidade"
                para="nova_unidade"
                :erro="novaUnidade.errors.nome"
            >
                <Input
                    id="nova_unidade"
                    v-model="novaUnidade.nome"
                    placeholder="Ex.: Unidade Centro"
                    data-test="nova-unidade"
                />
            </Campo>
            <Campo rotulo="Código (opcional)" para="novo_codigo">
                <Input id="novo_codigo" v-model="novaUnidade.codigo" />
            </Campo>
        </form>
    </CardDeSecao>

    <CardDeSecao
        titulo="Sistemas ligados"
        descricao="O identificador de cada unidade no sistema (unidade sem identificador não é aceita pelo sistema), o endereço dos avisos só desta empresa, ativa e principal. Ligar e tirar um sistema, o identificador da empresa e as credenciais vêm da ativação (aba Sistemas da empresa)."
        sem-padding
    >
        <p
            v-if="!ligacoes.length"
            class="px-5 py-4 text-sm text-muted-foreground"
        >
            Nenhum sistema ligado a esta empresa no Conectus.
        </p>
        <div
            v-for="l in ligacoes"
            :key="l.id"
            class="space-y-3 border-b border-border p-5 last:border-b-0"
            :data-test="`ligacao-${l.id}`"
        >
            <div class="min-w-0">
                <p class="font-semibold">
                    <Plug class="mr-1 inline size-4" />{{ l.sistema }}
                    <span class="font-normal text-muted-foreground">
                        · empresa no sistema:
                        <code>{{ l.id_externo }}</code></span
                    >
                </p>
                <p class="text-xs break-words text-muted-foreground">
                    <template v-if="l.gerida_pelo_ecossistema"
                        >Gerida pelo Ecossistema</template
                    >
                    <template v-if="l.credencial_propria">
                        · Com credencial própria (token e segredo dos avisos
                        desta empresa)</template
                    >
                    <template v-if="l.dominios.length">
                        · Domínios: {{ l.dominios.join(', ') }}</template
                    >
                </p>
            </div>
            <fieldset :disabled="!podeEditar" class="space-y-3">
                <Campo
                    rotulo="Endereço dos avisos desta empresa (opcional)"
                    :para="`lig_${l.id}_avisos`"
                    :erro="formsDeLigacao[l.id].errors.url_de_avisos"
                    ajuda="Só desta empresa, neste sistema. Vazio, os avisos vão ao endereço padrão do sistema."
                >
                    <Input
                        :id="`lig_${l.id}_avisos`"
                        v-model="formsDeLigacao[l.id].url_de_avisos"
                        placeholder="Endereço completo, com https"
                    />
                </Campo>
                <div class="grid gap-3 md:grid-cols-3">
                    <Campo
                        v-for="u in unidades"
                        :key="u.id"
                        :rotulo="u.nome"
                        :para="`lig_${l.id}_${u.id}`"
                    >
                        <Input
                            :id="`lig_${l.id}_${u.id}`"
                            v-model="
                                formsDeLigacao[l.id].unidades[String(u.id)]
                            "
                            placeholder="Identificador no sistema"
                        />
                    </Campo>
                </div>
                <p class="text-xs text-destructive">
                    {{ formsDeLigacao[l.id].errors.unidades }}
                </p>
                <div class="flex flex-wrap items-center gap-4">
                    <Label class="flex items-center gap-2"
                        ><Checkbox v-model="formsDeLigacao[l.id].ativo" />
                        Ativa</Label
                    >
                    <Label
                        class="flex items-center gap-2"
                        title="Com dois sistemas ligados, o tipo do principal vale para os envios automáticos, o robô e os textos padrão."
                        ><Checkbox v-model="formsDeLigacao[l.id].principal" />
                        Principal</Label
                    >
                </div>
            </fieldset>
        </div>
    </CardDeSecao>
    <BarraDeAcoes
        v-if="podeEditar"
        registro="unidades e ligações"
        :alterado="alterado"
        :processando="processando"
        enviar="clique"
        @salvar="salvar"
        @descartar="descartar"
    />
</template>
