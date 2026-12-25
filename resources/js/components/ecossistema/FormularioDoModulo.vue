<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { usarParteDaBarra } from '@/components/base/barraUnica';
import Campo from '@/components/base/Campo.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type ModuloDoSistema = {
    id: number;
    chave: string;
    nome: string;
    descricao: string | null;
    ordem: number;
    foraDoSistema: boolean;
    desligadoEm: number;
};

/**
 * Um módulo do sistema: a chave (a que o sistema usa; não muda), o nome, a descrição e a ordem.
 * Grava pela barra única da ficha do sistema ("Salvar" fecha o formulário; "Descartar" desfaz e
 * fecha); "Fechar" só fecha.
 */
const props = defineProps<{ sistemaId: number; modulo?: ModuloDoSistema }>();
const emit = defineEmits<{ fechar: [] }>();

const form = useForm({
    chave: props.modulo?.chave ?? '',
    nome: props.modulo?.nome ?? '',
    descricao: props.modulo?.descricao ?? '',
    ordem: props.modulo?.ordem ?? (null as number | null),
});

function salvar(): Promise<boolean> {
    return new Promise((resolve) => {
        let gravou = false;
        const opcoes = {
            preserveScroll: true,
            onSuccess: () => {
                gravou = true;
                emit('fechar');
            },
            onFinish: () => resolve(gravou),
        };

        if (props.modulo) {
            form.transform(({ chave: _chave, ...resto }) => resto).put(
                `/sistemas/${props.sistemaId}/modulos/${props.modulo.id}`,
                opcoes,
            );
        } else {
            form.post(`/sistemas/${props.sistemaId}/modulos`, opcoes);
        }
    });
}

function descartar(): void {
    form.reset();
    form.clearErrors();
    emit('fechar');
}

usarParteDaBarra({
    alterado: () => form.isDirty,
    processando: () => form.processing,
    salvar,
    descartar,
});
</script>

<template>
    <form class="grid gap-4" @submit.prevent="salvar">
        <div class="grid gap-4 sm:grid-cols-[1fr_1fr_8rem]">
            <Campo
                rotulo="Chave"
                para="modulo-chave"
                :erro="form.errors.chave"
                :ajuda="
                    modulo
                        ? 'A chave não muda.'
                        : 'A que o sistema usa (minúsculas e sublinhado).'
                "
            >
                <Input
                    id="modulo-chave"
                    v-model="form.chave"
                    class="font-mono"
                    maxlength="60"
                    required
                    :disabled="!!modulo"
                />
            </Campo>
            <Campo rotulo="Nome" para="modulo-nome" :erro="form.errors.nome">
                <Input
                    id="modulo-nome"
                    v-model="form.nome"
                    maxlength="120"
                    required
                />
            </Campo>
            <Campo rotulo="Ordem" para="modulo-ordem" :erro="form.errors.ordem">
                <Input
                    id="modulo-ordem"
                    v-model.number="form.ordem"
                    type="number"
                    min="0"
                />
            </Campo>
        </div>
        <Campo
            rotulo="Descrição (opcional)"
            para="modulo-descricao"
            :erro="form.errors.descricao"
        >
            <Input
                id="modulo-descricao"
                v-model="form.descricao"
                maxlength="500"
            />
        </Campo>
        <div class="flex gap-2">
            <Button
                type="button"
                size="sm"
                variant="ghost"
                data-test="fechar-modulo"
                @click="emit('fechar')"
                >Fechar</Button
            >
        </div>
    </form>
</template>
