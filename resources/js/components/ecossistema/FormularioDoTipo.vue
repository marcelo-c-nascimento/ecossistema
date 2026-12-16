<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Campo from '@/components/base/Campo.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { classeDoCampo } from '@/lib/estilos';

const props = defineProps<{
    tipo?: { id: number; nome: string; codigo: string; descricao: string | null };
    somenteLeitura?: boolean;
}>();

const form = useForm({
    nome: props.tipo?.nome ?? '',
    codigo: props.tipo?.codigo ?? '',
    descricao: props.tipo?.descricao ?? '',
});

function salvar(): void {
    if (props.tipo) {
        form.put(`/tipos-de-empresa/${props.tipo.id}`, { preserveScroll: true });
    } else {
        form.post('/tipos-de-empresa');
    }
}
</script>

<template>
    <form class="grid max-w-2xl gap-4" @submit.prevent="salvar">
        <div class="grid gap-4 sm:grid-cols-2">
            <Campo rotulo="Nome" para="tipo-nome" :erro="form.errors.nome">
                <Input
                    id="tipo-nome"
                    v-model="form.nome"
                    required
                    maxlength="80"
                    :disabled="somenteLeitura"
                />
            </Campo>
            <Campo
                rotulo="Código"
                para="tipo-codigo"
                :erro="form.errors.codigo"
                ajuda="Curto, em minúsculas e sem acento. É como os sistemas reconhecem o tipo."
            >
                <Input
                    id="tipo-codigo"
                    v-model="form.codigo"
                    required
                    maxlength="40"
                    :disabled="somenteLeitura"
                />
            </Campo>
        </div>
        <Campo rotulo="Descrição (opcional)" para="tipo-descricao">
            <textarea
                id="tipo-descricao"
                v-model="form.descricao"
                rows="2"
                :class="classeDoCampo"
                :disabled="somenteLeitura"
            />
        </Campo>
        <Button
            v-if="!somenteLeitura"
            type="submit"
            class="w-fit"
            :disabled="form.processing"
            >{{ tipo ? 'Salvar' : 'Cadastrar' }}</Button
        >
    </form>
</template>
