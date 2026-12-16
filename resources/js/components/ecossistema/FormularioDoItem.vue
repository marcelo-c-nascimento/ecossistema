<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Campo from '@/components/base/Campo.vue';
import CampoDoValor from '@/components/ecossistema/CampoDoValor.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { classeDoCampo, classeDoSelect } from '@/lib/estilos';
import { copiaDoValor, valorVazio } from '@/lib/valores';
import type {
    EspecieDoItem,
    ItemConfiguravel,
    ValorDoItem,
} from '@/types/ecossistema';

/** Declarar (ou editar) um item configurável de um sistema, subsistema ou serviço. */
const props = defineProps<{
    sistemaId: number;
    item?: ItemConfiguravel & { valores: number };
    especies: { valor: EspecieDoItem; rotulo: string }[];
}>();

const emit = defineEmits<{ fechar: [] }>();

const form = useForm<{
    chave: string;
    rotulo: string;
    grupo: string;
    especie: EspecieDoItem;
    padrao: ValorDoItem;
    ajuda: string;
    empresa_ajusta: boolean;
}>({
    chave: props.item?.chave ?? '',
    rotulo: props.item?.rotulo ?? '',
    grupo: props.item?.grupo ?? '',
    especie: props.item?.especie ?? 'texto',
    padrao: props.item
        ? copiaDoValor(props.item.especie, props.item.padrao)
        : valorVazio('texto'),
    ajuda: props.item?.ajuda ?? '',
    empresa_ajusta: props.item?.empresaAjusta ?? false,
});

watch(
    () => form.especie,
    (especie, antes) => {
        if (especie !== antes) {
            form.padrao = valorVazio(especie);
        }
    },
);

function salvar(): void {
    const opcoes = { preserveScroll: true, onSuccess: () => emit('fechar') };

    if (props.item) {
        form.put(`/sistemas/${props.sistemaId}/itens/${props.item.id}`, opcoes);
    } else {
        form.post(`/sistemas/${props.sistemaId}/itens`, opcoes);
    }
}
</script>

<template>
    <form
        class="grid gap-4 rounded-md border border-border bg-muted/30 p-4"
        data-test="formulario-do-item"
        @submit.prevent="salvar"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <Campo
                rotulo="Rótulo"
                para="item-rotulo"
                :erro="form.errors.rotulo"
                ajuda="Como aparece para a equipe."
            >
                <Input
                    id="item-rotulo"
                    v-model="form.rotulo"
                    required
                    maxlength="160"
                />
            </Campo>
            <Campo
                rotulo="Chave"
                para="item-chave"
                :erro="form.errors.chave"
                :ajuda="
                    item
                        ? 'A chave não muda: é por ela que o sistema lê o valor.'
                        : 'Por ela o sistema lê o valor: minúsculas, números e sublinhado.'
                "
            >
                <Input
                    id="item-chave"
                    v-model="form.chave"
                    required
                    maxlength="80"
                    :disabled="!!item"
                />
            </Campo>
            <Campo
                rotulo="Seção (opcional)"
                para="item-grupo"
                :erro="form.errors.grupo"
                ajuda="Junta itens parecidos na tela (ex.: Vocabulário)."
            >
                <Input id="item-grupo" v-model="form.grupo" maxlength="80" />
            </Campo>
            <Campo
                rotulo="Espécie"
                para="item-especie"
                :erro="form.errors.especie"
                :ajuda="
                    item?.valores
                        ? `Já há ${item.valores} valor(es) preenchido(s): a espécie só muda depois de limpá-los.`
                        : undefined
                "
            >
                <select
                    id="item-especie"
                    v-model="form.especie"
                    :class="classeDoSelect"
                    :disabled="!!item?.valores"
                >
                    <option
                        v-for="e in especies"
                        :key="e.valor"
                        :value="e.valor"
                    >
                        {{ e.rotulo }}
                    </option>
                </select>
            </Campo>
        </div>
        <Campo
            rotulo="Valor padrão"
            para="item-padrao"
            :erro="form.errors.padrao"
            ajuda="Vale quando o tipo, a área e a empresa não preenchem. Deixe neutro (serve para empresa de qualquer ramo)."
        >
            <CampoDoValor
                id="item-padrao"
                v-model="form.padrao"
                :especie="form.especie"
            />
        </Campo>
        <Campo rotulo="Ajuda (opcional)" para="item-ajuda">
            <textarea
                id="item-ajuda"
                v-model="form.ajuda"
                rows="2"
                :class="classeDoCampo"
            />
        </Campo>
        <label class="inline-flex items-center gap-2 text-sm">
            <input
                v-model="form.empresa_ajusta"
                type="checkbox"
                class="size-4 accent-primary"
            />
            A empresa pode ajustar este item só para ela
        </label>
        <div class="flex gap-2">
            <Button type="submit" :disabled="form.processing">{{
                item ? 'Salvar item' : 'Declarar item'
            }}</Button>
            <Button type="button" variant="outline" @click="emit('fechar')"
                >Cancelar</Button
            >
        </div>
    </form>
</template>
