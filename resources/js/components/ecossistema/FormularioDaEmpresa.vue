<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Campo from '@/components/base/Campo.vue';
import CampoFormatado from '@/components/base/CampoFormatado.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { classeDoCampo, classeDoSelect } from '@/lib/estilos';

export type TipoComAreas = {
    id: number;
    nome: string;
    areas: { id: number; nome: string }[];
};

export type DadosDaEmpresa = {
    id: number;
    codigo: string;
    nome: string;
    razao_social: string | null;
    documento: string | null;
    email: string | null;
    telefone: string | null;
    cidade: string | null;
    uf: string | null;
    observacoes: string | null;
    tipo_de_empresa_id: number;
    grupo: string | null;
    areas: number[];
    area_principal_id: number | null;
};

/** Os dados da empresa: código, nome, dados cadastrais, tipo, áreas e grupo. */
const props = defineProps<{
    empresa?: DadosDaEmpresa;
    tipos: TipoComAreas[];
    grupos: string[];
    somenteLeitura?: boolean;
}>();

const form = useForm({
    codigo: props.empresa?.codigo ?? '',
    nome: props.empresa?.nome ?? '',
    razao_social: props.empresa?.razao_social ?? '',
    documento: props.empresa?.documento ?? '',
    email: props.empresa?.email ?? '',
    telefone: props.empresa?.telefone ?? '',
    cidade: props.empresa?.cidade ?? '',
    uf: props.empresa?.uf ?? '',
    observacoes: props.empresa?.observacoes ?? '',
    tipo_de_empresa_id: props.empresa?.tipo_de_empresa_id ?? null,
    grupo: props.empresa?.grupo ?? '',
    areas: [...(props.empresa?.areas ?? [])],
    area_principal_id: props.empresa?.area_principal_id ?? null,
});

const areasDoTipo = computed(
    () => props.tipos.find((t) => t.id === form.tipo_de_empresa_id)?.areas ?? [],
);

// Trocar o tipo tira as áreas do tipo anterior.
watch(
    () => form.tipo_de_empresa_id,
    () => {
        const validas = new Set(areasDoTipo.value.map((a) => a.id));
        form.areas = form.areas.filter((id) => validas.has(id));

        if (form.area_principal_id && !validas.has(form.area_principal_id)) {
            form.area_principal_id = null;
        }
    },
);

watch(
    () => [...form.areas],
    (areas) => {
        if (form.area_principal_id && !areas.includes(form.area_principal_id)) {
            form.area_principal_id = null;
        }

        if (!form.area_principal_id && areas.length) {
            form.area_principal_id = areas[0];
        }
    },
);

function salvar(): void {
    if (props.empresa) {
        form.put(`/empresas/${props.empresa.id}`, { preserveScroll: true });
    } else {
        form.post('/empresas');
    }
}
</script>

<template>
    <form class="grid max-w-3xl gap-5" @submit.prevent="salvar">
        <div class="grid gap-4 sm:grid-cols-2">
            <Campo
                rotulo="Código"
                para="empresa-codigo"
                :erro="form.errors.codigo"
                :ajuda="
                    empresa
                        ? 'O código não muda: é o identificador da empresa em todos os sistemas.'
                        : 'O identificador curto que a empresa já usa (o mesmo em todos os sistemas). Minúsculas, números e hífen. Não muda depois.'
                "
            >
                <Input
                    id="empresa-codigo"
                    v-model="form.codigo"
                    required
                    maxlength="40"
                    :disabled="!!empresa || somenteLeitura"
                />
            </Campo>
            <Campo rotulo="Nome" para="empresa-nome" :erro="form.errors.nome">
                <Input
                    id="empresa-nome"
                    v-model="form.nome"
                    required
                    maxlength="120"
                    :disabled="somenteLeitura"
                />
            </Campo>
            <Campo
                rotulo="Razão social (opcional)"
                para="empresa-razao"
                :erro="form.errors.razao_social"
            >
                <Input
                    id="empresa-razao"
                    v-model="form.razao_social"
                    maxlength="160"
                    :disabled="somenteLeitura"
                />
            </Campo>
            <Campo
                rotulo="CNPJ ou CPF (opcional)"
                para="empresa-documento"
                :erro="form.errors.documento"
            >
                <Input
                    id="empresa-documento"
                    v-model="form.documento"
                    maxlength="20"
                    inputmode="numeric"
                    :disabled="somenteLeitura"
                />
            </Campo>
            <Campo
                rotulo="E-mail (opcional)"
                para="empresa-email"
                :erro="form.errors.email"
            >
                <Input
                    id="empresa-email"
                    v-model="form.email"
                    type="email"
                    :disabled="somenteLeitura"
                />
            </Campo>
            <Campo
                rotulo="Telefone (opcional)"
                para="empresa-telefone"
                :erro="form.errors.telefone"
            >
                <CampoFormatado
                    id="empresa-telefone"
                    v-model="form.telefone"
                    tipo="telefone"
                    :disabled="somenteLeitura"
                />
            </Campo>
            <Campo
                rotulo="Cidade (opcional)"
                para="empresa-cidade"
                :erro="form.errors.cidade"
            >
                <Input
                    id="empresa-cidade"
                    v-model="form.cidade"
                    maxlength="80"
                    :disabled="somenteLeitura"
                />
            </Campo>
            <Campo rotulo="UF (opcional)" para="empresa-uf" :erro="form.errors.uf">
                <Input
                    id="empresa-uf"
                    v-model="form.uf"
                    maxlength="2"
                    class="uppercase"
                    :disabled="somenteLeitura"
                />
            </Campo>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <Campo
                rotulo="Tipo de empresa"
                para="empresa-tipo"
                :erro="form.errors.tipo_de_empresa_id"
            >
                <select
                    id="empresa-tipo"
                    v-model="form.tipo_de_empresa_id"
                    required
                    :class="classeDoSelect"
                    :disabled="somenteLeitura"
                >
                    <option :value="null" disabled>Escolha</option>
                    <option v-for="t in tipos" :key="t.id" :value="t.id">
                        {{ t.nome }}
                    </option>
                </select>
            </Campo>
            <Campo
                rotulo="Grupo (opcional)"
                para="empresa-grupo"
                :erro="form.errors.grupo"
                ajuda="Para o mesmo dono com várias empresas. Digite um nome novo para criar o grupo."
            >
                <Input
                    id="empresa-grupo"
                    v-model="form.grupo"
                    list="grupos-de-empresas"
                    maxlength="120"
                    :disabled="somenteLeitura"
                />
                <datalist id="grupos-de-empresas">
                    <option v-for="g in grupos" :key="g" :value="g" />
                </datalist>
            </Campo>
        </div>

        <fieldset v-if="form.tipo_de_empresa_id" class="grid gap-2">
            <legend class="mb-1 text-sm font-medium">Áreas de atuação</legend>
            <p
                v-if="!areasDoTipo.length"
                class="text-sm text-muted-foreground"
            >
                Este tipo não tem áreas de atuação cadastradas.
            </p>
            <div
                v-for="a in areasDoTipo"
                :key="a.id"
                class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm"
            >
                <label class="inline-flex items-center gap-2">
                    <input
                        v-model="form.areas"
                        type="checkbox"
                        :value="a.id"
                        class="size-4 accent-primary"
                        :disabled="somenteLeitura"
                    />
                    {{ a.nome }}
                </label>
                <label
                    v-if="form.areas.length > 1 && form.areas.includes(a.id)"
                    class="inline-flex items-center gap-1.5 text-xs text-muted-foreground"
                >
                    <input
                        v-model="form.area_principal_id"
                        type="radio"
                        :value="a.id"
                        class="accent-primary"
                        :disabled="somenteLeitura"
                    />
                    principal
                </label>
            </div>
            <p
                v-if="form.areas.length > 1"
                class="text-xs text-muted-foreground"
            >
                Quando duas áreas mudam o mesmo item, vale a principal.
            </p>
            <InputError
                :message="form.errors.areas ?? form.errors.area_principal_id"
            />
        </fieldset>

        <Campo rotulo="Observações (opcional)" para="empresa-observacoes">
            <textarea
                id="empresa-observacoes"
                v-model="form.observacoes"
                rows="3"
                :class="classeDoCampo"
                :disabled="somenteLeitura"
            />
        </Campo>

        <Button
            v-if="!somenteLeitura"
            type="submit"
            class="w-fit"
            :disabled="form.processing"
            >{{ empresa ? 'Salvar' : 'Cadastrar empresa' }}</Button
        >
    </form>
</template>
