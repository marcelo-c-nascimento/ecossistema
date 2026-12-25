<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import { usarParteDaBarra } from '@/components/base/barraUnica';
import Campo from '@/components/base/Campo.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { classeDoCampo } from '@/lib/estilos';

/** Os dados de um item de Sistemas: nome, código, as três caixas e onde pode ser ligado. */
const props = defineProps<{
    sistema?: {
        id: number;
        nome: string;
        codigo: string;
        descricao: string | null;
        e_sistema: boolean;
        e_subsistema: boolean;
        e_servico: boolean;
        liga_em: number[];
    };
    opcoesDeOndeLigar: { id: number; nome: string }[];
    somenteLeitura?: boolean;
}>();

const form = useForm({
    nome: props.sistema?.nome ?? '',
    codigo: props.sistema?.codigo ?? '',
    descricao: props.sistema?.descricao ?? '',
    e_sistema: props.sistema?.e_sistema ?? false,
    e_subsistema: props.sistema?.e_subsistema ?? false,
    e_servico: props.sistema?.e_servico ?? false,
    liga_em: [...(props.sistema?.liga_em ?? [])],
});

const caixas = [
    {
        campo: 'e_sistema',
        rotulo: 'Sistema',
        texto: 'Produto que a empresa usa sozinho.',
    },
    {
        campo: 'e_subsistema',
        rotulo: 'Subsistema',
        texto: 'Produto que roda dentro de outro sistema, com telas próprias para a empresa. Diz em quais sistemas pode ser ligado.',
    },
    {
        campo: 'e_servico',
        rotulo: 'Serviço',
        texto: 'Aparece dentro dos sistemas, mas é configurado ou atendido pela MarkCel por fora. Pode ser ligado em qualquer Sistema. Ganha uma entrada no grupo "Serviços" do menu.',
    },
] as const;

function salvar(): Promise<boolean> {
    return new Promise((resolve) => {
        let gravou = false;

        if (props.sistema) {
            form.put(`/sistemas/${props.sistema.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    gravou = true;
                    form.defaults();
                },
                onFinish: () => resolve(gravou),
            });
        } else {
            form.post('/sistemas', {
                onSuccess: () => (gravou = true),
                onFinish: () => resolve(gravou),
            });
        }
    });
}

function descartar(): void {
    form.reset();
    form.clearErrors();
}

/** Na ficha do sistema, os dados entram na barra única da tela. */
const naBarraDaTela = usarParteDaBarra({
    ativa: () => !props.somenteLeitura,
    alterado: () => form.isDirty,
    processando: () => form.processing,
    salvar,
    descartar,
});
</script>

<template>
    <form class="grid max-w-3xl gap-5" @submit.prevent="salvar">
        <div class="grid gap-4 sm:grid-cols-2">
            <Campo rotulo="Nome" para="nome" :erro="form.errors.nome">
                <Input
                    id="nome"
                    v-model="form.nome"
                    required
                    maxlength="80"
                    :disabled="somenteLeitura"
                />
            </Campo>
            <Campo
                rotulo="Código"
                para="codigo"
                :erro="form.errors.codigo"
                :ajuda="
                    sistema
                        ? 'O código não muda depois de criado: os sistemas se referem a ele.'
                        : 'Curto, em minúsculas, sem acento (ex.: o nome do produto). Não muda depois.'
                "
            >
                <Input
                    id="codigo"
                    v-model="form.codigo"
                    required
                    maxlength="40"
                    :disabled="!!sistema || somenteLeitura"
                />
            </Campo>
        </div>
        <Campo rotulo="Descrição (opcional)" para="descricao">
            <textarea
                id="descricao"
                v-model="form.descricao"
                rows="2"
                :class="classeDoCampo"
                :disabled="somenteLeitura"
            />
        </Campo>

        <fieldset class="grid gap-3">
            <legend class="mb-1 text-sm font-medium">
                O que é (marque uma ou mais)
            </legend>
            <label
                v-for="c in caixas"
                :key="c.campo"
                class="flex items-start gap-3 rounded-md border border-border p-3"
            >
                <input
                    v-model="form[c.campo]"
                    type="checkbox"
                    class="mt-0.5 size-4 accent-primary"
                    :data-test="`caixa-${c.campo}`"
                    :disabled="somenteLeitura"
                />
                <span>
                    <span class="font-medium">{{ c.rotulo }}</span>
                    <span class="block text-xs text-muted-foreground">{{
                        c.texto
                    }}</span>
                </span>
            </label>
            <InputError
                :message="
                    form.errors.e_sistema ??
                    form.errors.e_subsistema ??
                    form.errors.e_servico
                "
            />
        </fieldset>

        <p
            v-if="form.e_servico && !form.e_subsistema"
            class="text-sm text-muted-foreground"
        >
            Como Serviço, pode ser ligado em qualquer item marcado como Sistema.
        </p>

        <fieldset v-if="form.e_subsistema" class="grid gap-2">
            <legend class="mb-1 text-sm font-medium">
                Em quais sistemas pode ser ligado
            </legend>
            <p
                v-if="!opcoesDeOndeLigar.length"
                class="text-sm text-muted-foreground"
            >
                Nenhum item marcado como Sistema ainda.
            </p>
            <label
                v-for="o in opcoesDeOndeLigar"
                :key="o.id"
                class="inline-flex items-center gap-2 text-sm"
            >
                <input
                    v-model="form.liga_em"
                    type="checkbox"
                    :value="o.id"
                    class="size-4 accent-primary"
                    :disabled="somenteLeitura"
                />
                {{ o.nome }}
            </label>
            <InputError
                :message="
                    form.errors.liga_em ??
                    Object.entries(form.errors).find(([k]) =>
                        k.startsWith('liga_em.'),
                    )?.[1]
                "
            />
        </fieldset>

        <BarraDeAcoes
            v-if="!somenteLeitura && !naBarraDaTela"
            registro="sistema"
            :criando="!sistema"
            :alterado="form.isDirty"
            :processando="form.processing"
            @descartar="descartar"
        />
    </form>
</template>
