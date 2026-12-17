<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import { CircleAlert, LoaderCircle, Trash2, TriangleAlert } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Campo from '@/components/base/Campo.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import type { PreviaDaExclusao } from '@/types/exclusao';

/**
 * A janela da exclusão de verdade: lista o que será apagado em cada sistema (o GET .../exclusao
 * de cada um), avisa que não tem volta e só libera o botão depois de digitar EXCLUIR e o código
 * da empresa. Serve para excluir a empresa inteira e para tirar um sistema ativado dela.
 */
const props = defineProps<{
    empresaId: number;
    codigo: string;
    /** Tirar só este sistema (contratação); sem: a empresa inteira. */
    contratacaoId?: number | null;
}>();

const aberta = defineModel<boolean>('aberta', { required: true });

const http = useHttp();
const previa = ref<PreviaDaExclusao | null>(null);
const erroDaPrevia = ref<string | null>(null);
const palavra = ref('');
const codigoDigitado = ref('');
const enviando = ref(false);
const erros = ref<Record<string, string | undefined>>({});

const endereco = computed(
    () =>
        `/empresas/${props.empresaId}/exclusao${props.contratacaoId ? `?contratacao=${props.contratacaoId}` : ''}`,
);

const liberado = computed(
    () =>
        previa.value !== null &&
        palavra.value.trim() === 'EXCLUIR' &&
        codigoDigitado.value.trim() === props.codigo &&
        !enviando.value,
);

const titulo = computed(() =>
    previa.value?.alvo
        ? `Tirar ${previa.value.alvo} da empresa`
        : 'Excluir a empresa',
);

watch(
    aberta,
    async (sim) => {
        if (!sim) {
            return;
        }

        previa.value = null;
        erroDaPrevia.value = null;
        palavra.value = '';
        codigoDigitado.value = '';
        erros.value = {};

        try {
            previa.value = (await http.get(endereco.value)) as PreviaDaExclusao;
        } catch {
            erroDaPrevia.value =
                'Não deu para ler o que será apagado. Feche e abra de novo.';
        }
    },
    { immediate: true },
);

function excluir(): void {
    if (!liberado.value) {
        return;
    }

    enviando.value = true;
    router.post(
        endereco.value,
        { palavra: palavra.value, codigo: codigoDigitado.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                aberta.value = false;
            },
            onError: (e) => {
                erros.value = e;
            },
            onFinish: () => {
                enviando.value = false;
            },
        },
    );
}
</script>

<template>
    <Dialog v-model:open="aberta">
        <DialogContent class="sm:max-w-2xl" data-test="janela-de-exclusao">
            <DialogHeader>
                <DialogTitle>{{ titulo }}</DialogTitle>
                <DialogDescription>
                    Apaga de verdade dentro de cada sistema, subsistema e
                    serviço: a base, os arquivos, as chaves e as ligações.
                    <strong>Não tem volta.</strong> Os registros ficam.
                </DialogDescription>
            </DialogHeader>

            <div class="max-h-[50vh] min-w-0 space-y-3 overflow-y-auto text-sm">
                <p
                    v-if="!previa && !erroDaPrevia"
                    class="flex items-center gap-2 text-muted-foreground"
                >
                    <LoaderCircle class="size-4 animate-spin" /> Perguntando a
                    cada sistema o que será apagado…
                </p>
                <p v-if="erroDaPrevia" class="text-destructive">
                    {{ erroDaPrevia }}
                </p>

                <template v-if="previa">
                    <div
                        v-for="p in previa.passos"
                        :key="p.chave"
                        class="rounded-md border border-border p-3"
                        :data-test="`previa-${p.chave}`"
                    >
                        <p class="font-medium break-words">
                            {{ p.sistema }} · {{ p.nome }}
                        </p>
                        <p
                            v-if="p.erro"
                            class="mt-1 flex items-start gap-2 text-xs break-words text-destructive"
                        >
                            <CircleAlert class="mt-0.5 size-3.5 shrink-0" />
                            {{ p.erro }} A exclusão vai parar aqui até o sistema
                            responder.
                        </p>
                        <ul
                            v-else-if="p.itens.length"
                            class="mt-1 space-y-0.5 text-xs text-muted-foreground"
                        >
                            <li
                                v-for="(item, i) in p.itens"
                                :key="i"
                                class="flex justify-between gap-3"
                            >
                                <span class="min-w-0 break-words">{{
                                    item.descricao
                                }}</span>
                                <span
                                    v-if="item.quantidade !== null"
                                    class="shrink-0 tabular-nums"
                                    >{{ item.quantidade }}</span
                                >
                            </li>
                        </ul>
                        <p v-else class="mt-1 text-xs text-muted-foreground">
                            O sistema não informou nada guardado.
                        </p>
                    </div>
                    <p
                        v-if="!previa.passos.length"
                        class="text-muted-foreground"
                    >
                        Nada ativado: nenhum sistema é chamado.
                    </p>
                    <p
                        v-if="previa.soNoEcossistema.length"
                        class="text-xs text-muted-foreground"
                    >
                        Sai só do Ecossistema (não foi ativado):
                        {{ previa.soNoEcossistema.join(', ') }}.
                    </p>
                </template>
            </div>

            <div
                class="flex items-start gap-2 rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm"
            >
                <TriangleAlert
                    class="mt-0.5 size-4 shrink-0 text-destructive"
                />
                <span
                    >Para confirmar, digite <strong>EXCLUIR</strong> e o código
                    da empresa (<strong>{{ codigo }}</strong>). Se um sistema
                    falhar no meio, a tela mostra onde parou e dá para tentar de
                    novo.</span
                >
            </div>

            <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="excluir">
                <Campo
                    rotulo="Digite EXCLUIR"
                    para="palavra"
                    :erro="erros.palavra"
                >
                    <Input
                        id="palavra"
                        v-model="palavra"
                        autocomplete="off"
                        data-test="exclusao-palavra"
                    />
                </Campo>
                <Campo
                    rotulo="Código da empresa"
                    para="codigo-da-empresa"
                    :erro="erros.codigo"
                >
                    <Input
                        id="codigo-da-empresa"
                        v-model="codigoDigitado"
                        autocomplete="off"
                        inputmode="numeric"
                        data-test="exclusao-codigo"
                    />
                </Campo>
                <InputError class="sm:col-span-2" :message="erros.exclusao" />
            </form>

            <DialogFooter>
                <Button variant="outline" @click="aberta = false"
                    >Voltar</Button
                >
                <Button
                    variant="destructive"
                    :disabled="!liberado"
                    data-test="exclusao-confirmar"
                    @click="excluir"
                    ><Trash2 />
                    {{
                        contratacaoId ? 'Tirar e apagar' : 'Excluir de vez'
                    }}</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
