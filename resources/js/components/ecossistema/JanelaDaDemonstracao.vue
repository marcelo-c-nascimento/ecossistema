<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CircleAlert,
    FlaskConical,
    LoaderCircle,
    ShieldCheck,
    TriangleAlert,
} from '@lucide/vue';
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
import type { PreviaDaDemonstracao } from '@/types/ecossistema';

/**
 * A janela de "Converter em demonstração" e de "Tirar da demonstração" (sistema já ativado ou
 * ligado do jeito antigo, com os subsistemas dentro dele). Primeiro passo: o que muda, a opção
 * (inserir a base junto, ou manter os dados e zerar a base, com o que será apagado em cada
 * sistema) e a palavra e o código da empresa. Segundo passo: a reconfirmação, com o resumo.
 */
const props = defineProps<{
    empresaId: number;
    codigo: string;
    contratacaoId: number;
    sistemaNome: string;
    sentido: 'converter' | 'tirar';
}>();

const aberta = defineModel<boolean>('aberta', { required: true });

const http = useHttp();
const previa = ref<PreviaDaDemonstracao | null>(null);
const erroDaPrevia = ref<string | null>(null);
const etapa = ref<'escolha' | 'reconfirmar'>('escolha');
const comBase = ref(false);
const destino = ref<'manter' | 'zerar' | null>(null);
const palavra = ref('');
const codigoDigitado = ref('');
const enviando = ref(false);
const erros = ref<Record<string, string | undefined>>({});

const endereco = computed(
    () =>
        `/empresas/${props.empresaId}/sistemas/${props.contratacaoId}/demonstracao`,
);
const converter = computed(() => props.sentido === 'converter');
const palavraPedida = computed(() =>
    converter.value
        ? 'DEMONSTRAÇÃO'
        : destino.value === 'zerar'
          ? 'ZERAR'
          : 'REAL',
);
const opcao = computed(() =>
    converter.value ? (comBase.value ? 'com_base' : 'sem_base') : destino.value,
);
const sistemas = computed(() =>
    previa.value?.sistemas.length
        ? previa.value.sistemas.join(', ')
        : props.sistemaNome,
);
const podeContinuar = computed(
    () =>
        previa.value !== null &&
        previa.value.recusa === null &&
        opcao.value !== null &&
        palavra.value.trim() === palavraPedida.value &&
        codigoDigitado.value.trim() === props.codigo,
);

watch(
    aberta,
    async (sim) => {
        if (!sim) {
            return;
        }

        previa.value = null;
        erroDaPrevia.value = null;
        etapa.value = 'escolha';
        comBase.value = false;
        destino.value = null;
        palavra.value = '';
        codigoDigitado.value = '';
        erros.value = {};

        try {
            previa.value = (await http.get(
                `${endereco.value}?sentido=${props.sentido}`,
            )) as PreviaDaDemonstracao;
        } catch {
            erroDaPrevia.value =
                'Não deu para ler o que muda em cada sistema. Feche e abra de novo.';
        }
    },
    { immediate: true },
);

function continuar(): void {
    if (podeContinuar.value) {
        etapa.value = 'reconfirmar';
    }
}

function confirmar(): void {
    if (!podeContinuar.value || enviando.value) {
        return;
    }

    enviando.value = true;
    router.post(
        endereco.value,
        {
            sentido: props.sentido,
            opcao: opcao.value,
            palavra: palavra.value,
            codigo: codigoDigitado.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                aberta.value = false;
            },
            onError: (e) => {
                erros.value = e;
                etapa.value = 'escolha';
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
        <DialogContent
            class="sm:max-w-2xl"
            :data-test="`janela-da-demonstracao-${sentido}`"
        >
            <DialogHeader>
                <DialogTitle>
                    {{
                        converter
                            ? `Converter ${sistemaNome} em demonstração`
                            : `Tirar ${sistemaNome} da demonstração`
                    }}
                    <span
                        v-if="etapa === 'reconfirmar'"
                        class="text-muted-foreground"
                    >
                        · confirme de novo</span
                    >
                </DialogTitle>
                <DialogDescription>
                    Vale para {{ sistemas }}. Os serviços de dentro acompanham o
                    sistema.
                </DialogDescription>
            </DialogHeader>

            <div class="max-h-[55vh] min-w-0 space-y-4 overflow-y-auto text-sm">
                <p
                    v-if="!previa && !erroDaPrevia"
                    class="flex items-center gap-2 text-muted-foreground"
                >
                    <LoaderCircle class="size-4 animate-spin" /> Perguntando a
                    cada sistema…
                </p>
                <p
                    v-if="erroDaPrevia"
                    class="text-destructive"
                    data-test="demonstracao-erro-da-previa"
                >
                    {{ erroDaPrevia }}
                </p>

                <p
                    v-if="previa?.recusa"
                    class="flex items-start gap-2 text-destructive"
                    data-test="demonstracao-recusa"
                >
                    <CircleAlert class="mt-0.5 size-4 shrink-0" />
                    {{ previa.recusa }}
                </p>

                <template
                    v-if="previa && !previa.recusa && etapa === 'escolha'"
                >
                    <div class="rounded-md border border-border p-3">
                        <p class="font-medium">O que muda</p>
                        <ul
                            v-if="converter"
                            class="mt-1 list-disc space-y-0.5 pl-5 text-muted-foreground"
                        >
                            <li>Aparece uma faixa no alto de toda tela.</li>
                            <li>
                                A marca "DEMONSTRAÇÃO" aparece em toda a tela.
                            </li>
                            <li>
                                O sistema para de enviar WhatsApp e e-mail de
                                verdade (fica só simulado).
                            </li>
                        </ul>
                        <ul
                            v-else
                            class="mt-1 list-disc space-y-0.5 pl-5 text-muted-foreground"
                        >
                            <li>Somem a faixa no alto e a marca.</li>
                            <li>
                                O sistema volta a enviar WhatsApp e e-mail de
                                verdade.
                            </li>
                        </ul>
                    </div>

                    <label
                        v-if="converter"
                        class="flex items-start gap-3 rounded-md border border-border p-3"
                    >
                        <input
                            v-model="comBase"
                            type="checkbox"
                            class="mt-0.5 size-4 accent-primary"
                            data-test="demonstracao-com-base"
                        />
                        <span>
                            <span class="font-medium"
                                >Inserir a base de demonstração junto com o que
                                já existe</span
                            >
                            <span
                                class="mt-1 flex items-start gap-2 text-xs text-aviso"
                            >
                                <TriangleAlert
                                    class="mt-0.5 size-3.5 shrink-0"
                                />
                                Os dados falsos se misturam aos reais e não dá
                                para separar depois. Também troca configurações
                                da empresa: os horários, a agenda, a secretária
                                virtual, os lembretes do financeiro e um
                                feriado. O nome, o endereço e o certificado
                                digital não são trocados.
                            </span>
                        </span>
                    </label>

                    <fieldset v-else class="space-y-2">
                        <legend class="mb-1 font-medium">
                            E os dados? (escolha uma)
                        </legend>
                        <label
                            class="flex items-start gap-3 rounded-md border border-border p-3"
                        >
                            <input
                                v-model="destino"
                                type="radio"
                                value="manter"
                                name="destino-dos-dados"
                                class="mt-0.5 size-4 accent-primary"
                                data-test="demonstracao-manter"
                            />
                            <span>
                                <span class="font-medium"
                                    >Manter os dados como estão</span
                                >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Tudo o que existe fica (inclusive os dados
                                    da demonstração, se foram inseridos).</span
                                >
                            </span>
                        </label>
                        <label
                            class="flex items-start gap-3 rounded-md border border-destructive/30 p-3"
                        >
                            <input
                                v-model="destino"
                                type="radio"
                                value="zerar"
                                name="destino-dos-dados"
                                class="mt-0.5 size-4 accent-primary"
                                data-test="demonstracao-zerar"
                            />
                            <span>
                                <span class="font-medium">Zerar a base</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Apaga tudo da empresa nesses sistemas e
                                    deixa como empresa nova.
                                    <strong class="text-destructive"
                                        >Não tem volta.</strong
                                    >
                                    Os administradores da empresa continuam e
                                    entram como antes.</span
                                >
                            </span>
                        </label>
                        <InputError :message="erros.opcao" />

                        <div
                            v-if="destino === 'zerar'"
                            class="space-y-2"
                            data-test="demonstracao-previa-do-zeramento"
                        >
                            <p class="font-medium">O que será apagado</p>
                            <div
                                v-for="z in previa.zeramento"
                                :key="z.chave"
                                class="rounded-md border border-border p-3"
                            >
                                <p class="font-medium break-words">
                                    {{ z.sistema }}
                                </p>
                                <p
                                    v-if="z.erro"
                                    class="mt-1 flex items-start gap-2 text-xs break-words text-destructive"
                                >
                                    <CircleAlert
                                        class="mt-0.5 size-3.5 shrink-0"
                                    />
                                    {{ z.erro }} O zerar vai parar aqui até o
                                    sistema responder.
                                </p>
                                <ul
                                    v-else
                                    class="mt-1 space-y-0.5 text-xs text-muted-foreground"
                                >
                                    <li
                                        v-for="(item, i) in z.itens"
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
                            </div>
                        </div>
                    </fieldset>

                    <div
                        class="flex items-start gap-2 rounded-md border border-aviso/30 bg-aviso-suave p-3"
                    >
                        <TriangleAlert class="mt-0.5 size-4 shrink-0" />
                        <span
                            >Para continuar, digite
                            <strong>{{ palavraPedida }}</strong> e o código da
                            empresa (<strong>{{ codigo }}</strong>). Depois vem
                            uma tela de reconfirmação.</span
                        >
                    </div>

                    <form
                        class="grid gap-3 sm:grid-cols-2"
                        @submit.prevent="continuar"
                    >
                        <Campo
                            :rotulo="`Digite ${palavraPedida}`"
                            para="demonstracao-palavra"
                            :erro="erros.palavra"
                        >
                            <Input
                                id="demonstracao-palavra"
                                v-model="palavra"
                                autocomplete="off"
                                data-test="demonstracao-palavra"
                            />
                        </Campo>
                        <Campo
                            rotulo="Código da empresa"
                            para="demonstracao-codigo"
                            :erro="erros.codigo"
                        >
                            <Input
                                id="demonstracao-codigo"
                                v-model="codigoDigitado"
                                autocomplete="off"
                                inputmode="numeric"
                                data-test="demonstracao-codigo"
                            />
                        </Campo>
                        <InputError
                            class="sm:col-span-2"
                            :message="erros.demonstracao ?? erros.sentido"
                        />
                    </form>
                </template>

                <div
                    v-if="previa && etapa === 'reconfirmar'"
                    class="space-y-3"
                    data-test="demonstracao-resumo"
                >
                    <p class="font-medium">Resumo do que vai acontecer</p>
                    <ul class="list-disc space-y-1 pl-5">
                        <template v-if="converter">
                            <li>
                                {{ sistemas }} de
                                {{ previa.empresa.nome }} (código {{ codigo }})
                                passam a ser <strong>demonstração</strong>:
                                faixa no alto, marca "DEMONSTRAÇÃO" em toda a
                                tela.
                            </li>
                            <li>
                                Nenhum WhatsApp nem e-mail sai de verdade
                                enquanto estiver assim.
                            </li>
                            <li v-if="comBase">
                                A base de demonstração é
                                <strong
                                    >inserida junto com o que já existe</strong
                                >: os dados falsos se misturam aos reais e não
                                dá para separar depois, e as configurações da
                                empresa (horários, agenda, secretária virtual,
                                lembretes do financeiro e feriado) são trocadas.
                            </li>
                            <li v-else>Nenhum dado é inserido nem apagado.</li>
                        </template>
                        <template v-else>
                            <li>
                                {{ sistemas }} de
                                {{ previa.empresa.nome }} (código {{ codigo }})
                                deixam de ser demonstração: somem a faixa e a
                                marca.
                            </li>
                            <li>
                                O WhatsApp e o e-mail
                                <strong>voltam a ser enviados de verdade</strong
                                >.
                            </li>
                            <li v-if="destino === 'zerar'">
                                <strong class="text-destructive"
                                    >A base é zerada</strong
                                >: tudo da empresa nesses sistemas é apagado e
                                ela fica como empresa nova (não tem volta). Os
                                administradores continuam e entram como antes.
                            </li>
                            <li v-else>Os dados ficam como estão.</li>
                        </template>
                        <li>
                            Os passos aparecem ao vivo na ficha; se algo falhar
                            no meio, dá para tentar de novo.
                        </li>
                    </ul>
                </div>
            </div>

            <DialogFooter>
                <template v-if="etapa === 'escolha'">
                    <Button variant="outline" @click="aberta = false"
                        >Cancelar</Button
                    >
                    <Button
                        :disabled="!podeContinuar"
                        data-test="demonstracao-continuar"
                        @click="continuar"
                        >Continuar</Button
                    >
                </template>
                <template v-else>
                    <Button variant="outline" @click="etapa = 'escolha'"
                        ><ArrowLeft /> Voltar</Button
                    >
                    <Button
                        :variant="
                            !converter && destino === 'zerar'
                                ? 'destructive'
                                : 'default'
                        "
                        :disabled="enviando"
                        data-test="demonstracao-confirmar"
                        @click="confirmar"
                    >
                        <FlaskConical v-if="converter" />
                        <ShieldCheck v-else />
                        {{
                            converter
                                ? 'Converter em demonstração'
                                : destino === 'zerar'
                                  ? 'Zerar e tirar da demonstração'
                                  : 'Tirar da demonstração'
                        }}
                    </Button>
                </template>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
