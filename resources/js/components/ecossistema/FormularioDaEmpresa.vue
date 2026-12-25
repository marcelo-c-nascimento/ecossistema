<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Campo from '@/components/base/Campo.vue';
import CampoFormatado from '@/components/base/CampoFormatado.vue';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import { usarParteDaBarra } from '@/components/base/barraUnica';
import { Input } from '@/components/ui/input';
import { classeDoCampo } from '@/lib/estilos';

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
    grupo: string | null;
};

/**
 * Os dados da empresa: nome, dados cadastrais e grupo. O código é do Ecossistema (gerado na
 * criação, 4 dígitos, nunca muda): só aparece para ler.
 */
const props = defineProps<{
    empresa?: DadosDaEmpresa;
    /** O código que a empresa nova vai ganhar (só para mostrar). */
    proximoCodigo?: string;
    grupos: string[];
    somenteLeitura?: boolean;
}>();

const form = useForm({
    nome: props.empresa?.nome ?? '',
    razao_social: props.empresa?.razao_social ?? '',
    documento: props.empresa?.documento ?? '',
    email: props.empresa?.email ?? '',
    telefone: props.empresa?.telefone ?? '',
    cidade: props.empresa?.cidade ?? '',
    uf: props.empresa?.uf ?? '',
    observacoes: props.empresa?.observacoes ?? '',
    grupo: props.empresa?.grupo ?? '',
});

function salvar(): Promise<boolean> {
    return new Promise((resolve) => {
        let gravou = false;

        if (props.empresa) {
            form.put(`/empresas/${props.empresa.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    gravou = true;
                    form.defaults();
                },
                onFinish: () => resolve(gravou),
            });
        } else {
            form.post('/empresas', {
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

/** Na ficha da empresa, os dados entram na barra única da tela. */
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
            <Campo
                rotulo="Código"
                para="empresa-codigo"
                :ajuda="
                    empresa
                        ? 'Gerado pelo Ecossistema. Não muda.'
                        : 'Gerado pelo Ecossistema ao cadastrar (o próximo da sequência).'
                "
            >
                <p
                    id="empresa-codigo"
                    class="flex h-10 items-center font-mono text-base font-semibold tabular-nums"
                    data-test="codigo"
                >
                    {{ empresa?.codigo ?? proximoCodigo ?? '—' }}
                </p>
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
            <Campo
                rotulo="UF (opcional)"
                para="empresa-uf"
                :erro="form.errors.uf"
            >
                <Input
                    id="empresa-uf"
                    v-model="form.uf"
                    maxlength="2"
                    class="uppercase"
                    :disabled="somenteLeitura"
                />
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

        <Campo rotulo="Observações (opcional)" para="empresa-observacoes">
            <textarea
                id="empresa-observacoes"
                v-model="form.observacoes"
                rows="3"
                :class="classeDoCampo"
                :disabled="somenteLeitura"
            />
        </Campo>

        <BarraDeAcoes
            v-if="!somenteLeitura && !naBarraDaTela"
            registro="empresa"
            :criando="!empresa"
            :alterado="form.isDirty"
            :processando="form.processing"
            @descartar="descartar"
        />
    </form>
</template>
