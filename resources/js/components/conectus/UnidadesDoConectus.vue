<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plug, Plus } from '@lucide/vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { classeDaTabela } from '@/lib/estilos';

/**
 * Empresas › a empresa › Sistemas › Painel do Conectus › Unidades e ligações: as unidades (filiais)
 * da empresa no Conectus e, em cada sistema ligado, o identificador de cada unidade, o endereço dos
 * avisos só desta empresa, ativa e principal. Ligar, tirar, o identificador da empresa e as
 * credenciais da ligação são da ativação (Empresas › a empresa › Sistemas).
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

function criarUnidade(): void {
    novaUnidade.post(`${props.painel}/unidades`, {
        preserveScroll: true,
        onSuccess: () => novaUnidade.reset(),
    });
}

function salvarUnidade(id: number): void {
    formsDeUnidade[id].put(`${props.painel}/unidades/${id}`, {
        preserveScroll: true,
    });
}

function salvarLigacao(id: number): void {
    formsDeLigacao[id].put(`${props.painel}/ligacoes/${id}`, {
        preserveScroll: true,
    });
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
                    <th></th>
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
                    <td class="w-28 text-right">
                        <Button
                            v-if="podeEditar"
                            size="sm"
                            variant="outline"
                            :disabled="formsDeUnidade[u.id].processing"
                            @click="salvarUnidade(u.id)"
                            >Salvar</Button
                        >
                    </td>
                </tr>
            </tbody>
        </table>
        <p v-else class="px-5 py-4 text-sm text-muted-foreground">
            A empresa ainda não tem unidades no Conectus.
        </p>
        <form
            v-if="podeEditar"
            class="grid gap-3 border-t border-border p-4 sm:grid-cols-[1fr_10rem_auto] sm:items-start"
            @submit.prevent="criarUnidade"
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
                    required
                />
            </Campo>
            <Campo rotulo="Código (opcional)" para="novo_codigo">
                <Input id="novo_codigo" v-model="novaUnidade.codigo" />
            </Campo>
            <Button
                type="submit"
                class="sm:mt-6"
                :disabled="novaUnidade.processing"
                data-test="adicionar-unidade"
                ><Plus /> Adicionar</Button
            >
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
                    <Button
                        v-if="podeEditar"
                        size="sm"
                        class="ml-auto"
                        :disabled="formsDeLigacao[l.id].processing"
                        :data-test="`salvar-ligacao-${l.id}`"
                        @click="salvarLigacao(l.id)"
                        >Salvar ligação</Button
                    >
                </div>
            </fieldset>
        </div>
    </CardDeSecao>
</template>
