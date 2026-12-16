<script setup lang="ts">
/**
 * O campo único de data, hora, mês e telefone do sistema (as regras em `lib/camposFormatados.ts`).
 *
 * Datas: a tela mostra DD/MM/AAAA (HH:MM, MM/AAAA) e o `v-model` continua o valor do servidor
 * ("AAAA-MM-DD", "AAAA-MM-DDTHH:MM", "HH:MM", "AAAA-MM"). Enquanto a pessoa digita, o valor só muda
 * com a data completa e válida; ao sair do campo (ou com Enter), o que faltar é completado com a
 * data e a hora atuais no fuso da empresa (`embutido.empresa.fuso`, ou a prop `empresa` da página
 * pública; no Painel MarkCel, o do navegador). A prop `fuso` troca o fuso: `null` é o do
 * navegador, para o valor que a tela já monta e lê no horário do navegador. O botão do calendário
 * abre o seletor do navegador.
 *
 * Telefones: o `v-model` é o texto com a máscara, como antes; só entram dígitos, no máximo os da
 * máscara, e o 9 do celular antigo é acrescentado ao colar e ao sair. O internacional ("+" e outro
 * DDI) fica com o "+" e os dígitos.
 *
 * Os atributos (id, aria-*, data-test, placeholder, disabled) vão para o campo de texto. Os
 * eventos `blur` e `change` saem depois do valor completado; o `change` traz o valor novo.
 */
import { CalendarDays } from '@lucide/vue';
import { usePage } from '@inertiajs/vue3';
import type { HTMLAttributes } from 'vue';
import { computed, ref, useAttrs, useTemplateRef, watch } from 'vue';
import { CLASSE_DO_INPUT } from '@/components/ui/input';
import type { TipoDoCampoFormatado } from '@/lib/camposFormatados';
import {
    agoraNoFuso,
    completarAoSair,
    dataParaATela,
    digitosAntes,
    digitosDoTelefone,
    ehTipoDeData,
    instrucaoDoCampo,
    interpretarAoDigitar,
    posicaoDepoisDosDigitos,
    telefoneInternacional,
} from '@/lib/camposFormatados';
import { mascararCelular, mascararTelefone } from '@/lib/mascaras';
import { cn } from '@/lib/utils';

defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        tipo: TipoDoCampoFormatado;
        modelValue?: string | number | null;
        class?: HTMLAttributes['class'];
        /** O menor e o maior valor no calendário ("AAAA-MM-DD"...). O servidor confere. */
        min?: string | null;
        max?: string | null;
        /** Mostra e completa os segundos nos campos com hora. */
        segundos?: boolean;
        /** O fuso de "agora" ao completar; `null` é o do navegador. Sem a prop, o da empresa. */
        fuso?: string | null;
    }>(),
    {
        modelValue: '',
        min: null,
        max: null,
        segundos: false,
        fuso: undefined,
    },
);

const emit = defineEmits<{
    'update:modelValue': [valor: string];
    blur: [evento: FocusEvent];
    change: [valor: string];
}>();

const attrs = useAttrs();
const page = usePage();
const campo = useTemplateRef<HTMLInputElement>('campo');
const seletor = useTemplateRef<HTMLInputElement>('seletor');

const tipoDeData = computed(() =>
    ehTipoDeData(props.tipo) ? props.tipo : null,
);

const TIPO_DO_SELETOR = {
    data: 'date',
    'data-e-hora': 'datetime-local',
    mes: 'month',
} as const;

const tipoDoSeletor = computed(() =>
    tipoDeData.value && tipoDeData.value !== 'hora'
        ? TIPO_DO_SELETOR[tipoDeData.value]
        : null,
);

const desabilitado = computed(
    () => attrs.disabled !== undefined && attrs.disabled !== false,
);

function mascararTelefoneDoTipo(digitos: string): string {
    return props.tipo === 'celular'
        ? mascararCelular(digitos)
        : mascararTelefone(digitos);
}

/** O telefone na tela: o internacional com o "+", o brasileiro com a máscara. */
function telefoneNaTela(texto: string, completar = false): string {
    return (
        telefoneInternacional(texto) ??
        mascararTelefoneDoTipo(digitosDoTelefone(texto, completar))
    );
}

/** O texto da tela para um valor do formulário. */
function paraATela(valor: string | number | null | undefined): string {
    const texto = valor === null || valor === undefined ? '' : String(valor);

    if (tipoDeData.value) {
        return dataParaATela(texto, tipoDeData.value, props.segundos);
    }

    return telefoneNaTela(texto);
}

const texto = ref(paraATela(props.modelValue));
let ultimoEmitido = String(props.modelValue ?? '');
let valorNoFoco = ultimoEmitido;

watch(
    () => props.modelValue,
    (valor) => {
        if (String(valor ?? '') !== ultimoEmitido) {
            ultimoEmitido = String(valor ?? '');
            texto.value = paraATela(valor);
        }
    },
);

function emitirValor(valor: string): void {
    if (valor === ultimoEmitido) {
        return;
    }

    ultimoEmitido = valor;
    emit('update:modelValue', valor);
}

function elementoDoCampo(): HTMLInputElement | null {
    return campo.value ?? null;
}

/** Põe o texto no campo, mantendo o cursor depois dos mesmos dígitos. */
function mostrar(
    elemento: HTMLInputElement,
    novo: string,
    digitos: number,
    noFim: boolean,
): void {
    texto.value = novo;
    elemento.value = novo;

    if (!noFim && document.activeElement === elemento) {
        const posicao = posicaoDepoisDosDigitos(novo, digitos);
        elemento.setSelectionRange(posicao, posicao);
    }
}

function aoDigitar(evento: Event): void {
    const elemento = evento.target as HTMLInputElement;
    const bruto = elemento.value;
    const cursor = elemento.selectionStart ?? bruto.length;
    const noFim = cursor >= bruto.length;
    const digitos = digitosAntes(bruto, cursor);

    if (tipoDeData.value) {
        const interpretada = interpretarAoDigitar(
            bruto,
            tipoDeData.value,
            props.segundos,
        );
        mostrar(elemento, interpretada.texto, digitos, noFim);

        if (interpretada.valido) {
            emitirValor(interpretada.valor);

            // Como no campo nativo: a data completa já é uma mudança (os filtros e a
            // validação ligados ao `change` não esperam a pessoa sair do campo).
            if (
                interpretada.valor !== '' &&
                interpretada.valor !== valorNoFoco
            ) {
                valorNoFoco = interpretada.valor;
                emit('change', interpretada.valor);
            }
        }

        return;
    }

    const colado = (evento as InputEvent).inputType === 'insertFromPaste';
    const novo = telefoneNaTela(bruto, colado);
    mostrar(elemento, novo, digitos, noFim || colado);
    emitirValor(novo);
}

/** O fuso de "agora": o da prop, o da página ou o do navegador. */
function fusoDeAgora(): string | null {
    if (props.fuso !== undefined) {
        return props.fuso;
    }

    try {
        const empresaDaPagina = page.props.empresa as
            | { fuso?: string }
            | null
            | undefined;

        return empresaDaPagina?.fuso ?? null;
    } catch {
        return null;
    }
}

/** Completa o que falta (a data e a hora atuais, o 9 do celular) e manda o valor. */
function completar(): string {
    if (tipoDeData.value) {
        const completada = completarAoSair(
            texto.value,
            tipoDeData.value,
            agoraNoFuso(fusoDeAgora()),
            props.segundos,
        );
        texto.value = completada.texto;
        emitirValor(completada.valor);

        return completada.valor;
    }

    const novo = telefoneNaTela(texto.value, true);
    texto.value = novo;
    emitirValor(novo);

    return novo;
}

function aoEntrar(): void {
    valorNoFoco = ultimoEmitido;
}

function aoSair(evento: FocusEvent): void {
    const valor = completar();
    emit('blur', evento);

    if (valor !== valorNoFoco) {
        valorNoFoco = valor;
        emit('change', valor);
    }
}

function aoConfirmar(): void {
    const valor = completar();

    if (valor !== valorNoFoco) {
        valorNoFoco = valor;
        emit('change', valor);
    }
}

function abrirOCalendario(): void {
    const elemento = seletor.value;

    if (!elemento || desabilitado.value) {
        return;
    }

    try {
        elemento.showPicker();
    } catch {
        elemento.focus();
        elemento.click();
    }
}

function aoEscolherNoCalendario(evento: Event): void {
    const valor = (evento.target as HTMLInputElement).value;

    if (!valor || !tipoDeData.value) {
        return;
    }

    texto.value = paraATela(valor);
    emitirValor(valor);
    valorNoFoco = valor;
    emit('change', valor);
    elementoDoCampo()?.focus();
}

/** O valor do calendário: só o que ele entende (o valor válido do formulário). */
const valorDoSeletor = computed(() =>
    tipoDeData.value && /^\d{4}-\d{2}/.test(String(props.modelValue ?? ''))
        ? String(props.modelValue)
        : '',
);
</script>

<template>
    <div :class="cn('relative', props.class)" data-slot="campo-formatado">
        <input
            ref="campo"
            :value="texto"
            data-slot="input"
            :type="tipoDeData ? 'text' : 'tel'"
            :inputmode="tipoDeData ? 'numeric' : 'tel'"
            :placeholder="
                tipoDeData
                    ? instrucaoDoCampo(tipoDeData, segundos)
                    : 'DDD + número'
            "
            :autocomplete="tipoDeData ? 'off' : 'tel-national'"
            v-bind="attrs"
            :class="
                cn(CLASSE_DO_INPUT, tipoDoSeletor ? 'pr-9' : '', props.class)
            "
            :data-tipo-do-campo="tipo"
            @input="aoDigitar"
            @focus="aoEntrar"
            @blur="aoSair"
            @keydown.enter="aoConfirmar"
        />
        <template v-if="tipoDoSeletor">
            <button
                type="button"
                tabindex="-1"
                class="absolute top-1/2 right-1 inline-flex size-7 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground disabled:pointer-events-none disabled:opacity-50"
                :disabled="desabilitado"
                aria-label="Escolher no calendário"
                data-test="abrir-calendario"
                @click="abrirOCalendario"
            >
                <CalendarDays class="size-4" aria-hidden="true" />
            </button>
            <input
                ref="seletor"
                :type="tipoDoSeletor"
                :value="valorDoSeletor"
                :min="min ?? undefined"
                :max="max ?? undefined"
                tabindex="-1"
                aria-hidden="true"
                class="pointer-events-none absolute right-0 bottom-0 size-px opacity-0"
                @change="aoEscolherNoCalendario"
            />
        </template>
    </div>
</template>
