<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Copy, Plug, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import { toast } from 'vue-sonner';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { confirmar } from '@/lib/confirmar';
import { classeDoSelect, dataEHora } from '@/lib/estilos';

type CampoDaIntegracao = {
    chave: string;
    rotulo: string;
    secreto: boolean;
    opcional?: boolean;
    ajuda?: string;
    padrao?: string;
    opcoes?: { valor: string; rotulo: string }[];
};

type Integracao = {
    tipo: string;
    rotulo: string;
    descricao: string;
    campos: CampoDaIntegracao[];
    cadastrada: boolean;
    ativa: boolean;
    valores: Record<string, string | null>;
    preenchidas: Record<string, boolean>;
    testadaEm: string | null;
    resultadoDoTeste: string | null;
    ultimaRecusa?: { mensagem: string | null; em: string | null } | null;
};

/**
 * Empresas › a empresa › Sistemas › Painel do Conectus › Integrações: as chaves dos serviços
 * externos da empresa no Conectus (IA, Google, Firecrawl, ERP), com o teste. Os segredos nunca
 * voltam para a tela: em branco, fica o guardado. Uma barra só para a aba: "Salvar" grava as
 * integrações alteradas, uma depois da outra.
 */
const props = defineProps<{
    /** O endereço do painel da empresa (a gravação vai a {painel}/integracoes/{tipo}). */
    painel: string;
    podeEditar: boolean;
    dados: { retornoDoGoogle: string; integracoes: Integracao[] };
}>();

const base = `${props.painel}/integracoes`;
const retornoDoGoogle = props.dados.retornoDoGoogle;
const integracoes = props.dados.integracoes;

const forms = Object.fromEntries(
    integracoes.map((i) => [
        i.tipo,
        useForm({
            ativa: i.cadastrada ? i.ativa : true,
            credenciais: Object.fromEntries(
                i.campos.map((c) => [
                    c.chave,
                    c.secreto
                        ? ''
                        : (i.valores[c.chave] ??
                          (c.opcoes ? c.padrao : '') ??
                          ''),
                ]),
            ) as Record<string, string>,
        }),
    ]),
);

const tipos = integracoes.map((i) => i.tipo);
const alterado = computed(() => tipos.some((t) => forms[t].isDirty));
const processando = computed(() => tipos.some((t) => forms[t].processing));

/**
 * Grava uma integração. Antes da última, a resposta não traz os dados de novo (`only`): a aba se
 * monta de novo com os dados que chegam, e as outras alterações ainda não foram gravadas.
 */
function salvarUma(tipo: string, ultima: boolean): Promise<boolean> {
    return new Promise((resolve) => {
        let gravou = false;
        forms[tipo].put(`${base}/${tipo}`, {
            preserveScroll: true,
            ...(ultima ? {} : { only: ['erro'] }),
            onSuccess: () => {
                gravou = true;

                for (const c of integracoes.find((i) => i.tipo === tipo)
                    ?.campos ?? []) {
                    if (c.secreto) {
                        forms[tipo].credenciais[c.chave] = '';
                    }
                }

                forms[tipo].defaults();
            },
            onFinish: () => resolve(gravou),
        });
    });
}

async function salvar(): Promise<void> {
    const alteradas = tipos.filter((t) => forms[t].isDirty);

    for (const [n, tipo] of alteradas.entries()) {
        if (!(await salvarUma(tipo, n === alteradas.length - 1))) {
            return;
        }
    }
}

function descartar(): void {
    for (const t of tipos) {
        forms[t].reset();
        forms[t].clearErrors();
    }
}

function testar(tipo: string): void {
    router.post(`${base}/${tipo}/testar`, {}, { preserveScroll: true });
}

async function remover(i: Integracao): Promise<void> {
    if (
        await confirmar({
            titulo: `Remover ${i.rotulo}?`,
            descricao:
                'As chaves são apagadas e a função fica desligada para a empresa.',
            confirmar: 'Remover',
            perigo: true,
        })
    ) {
        router.delete(`${base}/${i.tipo}`, { preserveScroll: true });
    }
}

function copiar(texto: string): void {
    void navigator.clipboard?.writeText(texto);
    toast.success('Copiado.');
}
</script>

<template>
    <p class="text-sm text-muted-foreground">
        Chaves dos serviços externos desta empresa. Sem a chave, a função
        aparece desligada na empresa, com aviso. Os segredos nunca voltam para a
        tela: deixe em branco para manter.
    </p>
    <div class="space-y-6">
        <CardDeSecao
            v-for="i in integracoes"
            :key="i.tipo"
            :titulo="i.rotulo"
            :descricao="i.descricao"
            :data-test="`integracao-${i.tipo}`"
        >
            <template #acao>
                <span
                    class="rounded px-2 py-0.5 text-xs"
                    :class="
                        i.cadastrada && i.ativa
                            ? 'bg-primary-soft text-primary'
                            : 'bg-muted text-muted-foreground'
                    "
                    >{{
                        i.cadastrada && i.ativa ? 'Ligada' : 'Desligada'
                    }}</span
                >
            </template>

            <form
                class="grid gap-4 sm:grid-cols-2"
                @submit.prevent="salvar"
            >
                <fieldset :disabled="!podeEditar" class="contents">
                    <Campo
                        v-for="c in i.campos"
                        :key="c.chave"
                        :rotulo="c.rotulo + (c.opcional ? ' (opcional)' : '')"
                        :para="`${i.tipo}_${c.chave}`"
                        :ajuda="
                            c.secreto && i.preenchidas[c.chave]
                                ? 'Guardado. Preencha só para trocar.'
                                : c.ajuda
                        "
                        :erro="
                            (forms[i.tipo].errors as Record<string, string>)[
                                `credenciais.${c.chave}`
                            ]
                        "
                    >
                        <select
                            v-if="c.opcoes"
                            :id="`${i.tipo}_${c.chave}`"
                            v-model="forms[i.tipo].credenciais[c.chave]"
                            :class="classeDoSelect"
                            :data-test="`${i.tipo}-${c.chave}`"
                        >
                            <option
                                v-for="o in c.opcoes"
                                :key="o.valor"
                                :value="o.valor"
                            >
                                {{ o.rotulo }}
                            </option>
                        </select>
                        <Input
                            v-else
                            :id="`${i.tipo}_${c.chave}`"
                            v-model="forms[i.tipo].credenciais[c.chave]"
                            :type="c.secreto ? 'password' : 'text'"
                            autocomplete="off"
                            :placeholder="
                                c.secreto && i.preenchidas[c.chave]
                                    ? '••••••••'
                                    : (c.padrao ?? '')
                            "
                            :data-test="`${i.tipo}-${c.chave}`"
                        />
                    </Campo>
                    <div
                        v-if="i.tipo === 'google'"
                        class="text-sm text-muted-foreground sm:col-span-2"
                    >
                        Endereço de retorno para cadastrar no Google Cloud:
                        <code class="rounded bg-muted px-1">{{
                            retornoDoGoogle
                        }}</code>
                        <Button
                            type="button"
                            size="icon-sm"
                            variant="ghost"
                            aria-label="Copiar"
                            @click="copiar(retornoDoGoogle)"
                            ><Copy
                        /></Button>
                    </div>
                    <p
                        v-if="i.ultimaRecusa"
                        class="rounded-md border border-aviso bg-aviso-suave px-3 py-2 text-sm text-aviso sm:col-span-2"
                        :data-test="`recusa-${i.tipo}`"
                    >
                        {{ i.ultimaRecusa.mensagem }}
                        <span v-if="i.ultimaRecusa.em" class="text-xs"
                            >({{ dataEHora(i.ultimaRecusa.em) }})</span
                        >
                    </p>
                    <Label
                        class="flex items-center gap-2 font-normal sm:col-span-2"
                    >
                        <Checkbox v-model="forms[i.tipo].ativa" />
                        Ligada
                    </Label>
                    <div
                        class="flex flex-wrap items-center gap-2 sm:col-span-2"
                    >
                        <Button
                            v-if="podeEditar && i.cadastrada"
                            type="button"
                            variant="outline"
                            :data-test="`testar-${i.tipo}`"
                            @click="testar(i.tipo)"
                            ><Plug /> Testar</Button
                        >
                        <Button
                            v-if="podeEditar && i.cadastrada"
                            type="button"
                            variant="ghost"
                            @click="remover(i)"
                            ><Trash2 /> Remover</Button
                        >
                        <span
                            v-if="i.testadaEm"
                            class="text-xs text-muted-foreground"
                            :data-test="`teste-${i.tipo}`"
                            >{{ dataEHora(i.testadaEm) }}:
                            {{ i.resultadoDoTeste }}</span
                        >
                    </div>
                </fieldset>
            </form>
        </CardDeSecao>
    </div>
    <BarraDeAcoes
        v-if="podeEditar"
        registro="integrações da empresa"
        :alterado="alterado"
        :processando="processando"
        enviar="clique"
        @salvar="salvar"
        @descartar="descartar"
    />
</template>
