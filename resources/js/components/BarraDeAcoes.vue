<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';

/**
 * A barra de ações de tudo o que grava (padrão em docs/PADROES-DE-INTERFACE.md, "Barra de ações";
 * a mesma do Encorpus e do Conectus).
 *
 * Na tela: fixa embaixo, sempre à vista enquanto a página rola, na largura toda da área de
 * conteúdo (respeita o menu lateral); fica no fim do formulário e reserva o espaço dela, então
 * nada fica coberto. Na janela (`janela`): os mesmos botões no rodapé do diálogo, no lugar do
 * DialogFooter.
 *
 * "Descartar" e "Salvar" nascem desativados e só se ativam com alguma alteração (`alterado`, em
 * geral o form.isDirty do Inertia: desfazer à mão desativa de novo). Descartar devolve o gravado
 * (na criação, limpa) e continua na tela. Outros botões da tela entram no slot `acoes`, com o
 * nome que têm; o resumo dos erros, no `inicio`.
 *
 * "Salvar" é o envio do <form> em volta (ou do `formulario`, pelo id); com `enviar="clique"`, é
 * um botão comum que emite `salvar`.
 */
type Props = {
    /** O nome do registro na tela, para os balões: "pessoa" vira "cadastro de pessoa". */
    registro: string;
    /** Criando um registro novo (os balões mudam: criar ou salvar as alterações). */
    criando?: boolean;
    /** Alguma coisa na tela difere do gravado. */
    alterado: boolean;
    processando?: boolean;
    /** No rodapé de um diálogo, e não fixa embaixo da tela. */
    janela?: boolean;
    /** "formulario": Salvar envia o <form>; "clique": Salvar emite `salvar`. */
    enviar?: 'formulario' | 'clique';
    /** O id do <form> que o Salvar envia, quando a barra fica fora dele. */
    formulario?: string;
};

const props = withDefaults(defineProps<Props>(), {
    criando: false,
    processando: false,
    janela: false,
    enviar: 'formulario',
    formulario: undefined,
});

const emit = defineEmits<{ descartar: []; salvar: [] }>();

const dicaDoDescartar = computed(() =>
    props.criando
        ? 'Descarta a criação deste registro.'
        : 'Descarta as alterações neste registro.',
);
const dicaDoSalvar = computed(() =>
    props.criando
        ? `Cria um novo cadastro de ${props.registro}.`
        : `Salva as alterações neste cadastro de ${props.registro}.`,
);
const desativados = computed(() => !props.alterado || props.processando);
const tipoDoSalvar = computed(() =>
    props.enviar === 'clique' ? 'button' : 'submit',
);

function aoSalvar(): void {
    if (props.enviar === 'clique' && !desativados.value) {
        emit('salvar');
    }
}

/*
 * Na tela, a barra é fixa e ocupa toda a largura da área de conteúdo (o <main> que rola), mesmo
 * quando o formulário é mais estreito: acompanha o menu lateral recolhido ou aberto e a barra de
 * rolagem. O espaço reservado (`espaco`) fica no fim do formulário, com a altura da barra.
 */
const espaco = ref<HTMLElement | null>(null);
const barra = ref<HTMLElement | null>(null);
const posicao = ref<Record<string, string>>({
    left: '0px',
    right: '0px',
    bottom: '0px',
});
const altura = ref(0);
let observador: ResizeObserver | null = null;
let area: HTMLElement | null = null;

function medir(): void {
    if (barra.value) {
        altura.value = barra.value.offsetHeight;
    }

    if (!area) {
        return;
    }

    const r = area.getBoundingClientRect();
    posicao.value = {
        left: `${r.left}px`,
        width: `${area.clientWidth}px`,
        bottom: `${Math.max(0, window.innerHeight - r.bottom)}px`,
    };
}

/**
 * Fora da janela a barra vai para o <body> (Teleport): um cartão com animação (transform) em volta
 * mudaria a referência do "fixa" e ela apareceria no meio da tela. O Salvar envia o formulário pelo
 * id dele (o informado ou o do <form> em volta, que ganha um id se não tem).
 */
const idDoFormulario = ref<string | undefined>(props.formulario);
let proximoFormulario = 0;

onMounted(() => {
    if (props.janela) {
        return;
    }

    const formulario = espaco.value?.closest('form');

    if (formulario && !props.formulario) {
        formulario.id ||= `formulario-da-barra-${++proximoFormulario}`;
        idDoFormulario.value = formulario.id;
    }

    // O <main> do PainelLayout é a coluna estreita do meio (max-w-6xl): a barra mede a coluna
    // inteira ao lado do menu, que é quem o contém.
    const coluna = espaco.value?.closest('main');
    area = coluna?.parentElement ?? coluna ?? null;
    observador = new ResizeObserver(medir);
    [area, barra.value].forEach((e) => e && observador?.observe(e));
    window.addEventListener('resize', medir);
    medir();
});

onBeforeUnmount(() => {
    observador?.disconnect();
    window.removeEventListener('resize', medir);
});
</script>

<template>
    <div
        v-if="!janela"
        ref="espaco"
        aria-hidden="true"
        :style="{ height: `${altura}px` }"
    />
    <Teleport to="body" :disabled="janela">
        <div
            ref="barra"
            :class="
                janela
                    ? 'w-full'
                    : 'fixed z-30 rounded-t-2xl border-x border-t border-primary/25 bg-primary-soft px-4 py-2.5 shadow-[0_-8px_24px_-12px_rgb(0_0_0/0.18)] backdrop-blur-lg supports-[backdrop-filter]:bg-primary-soft/85 dark:bg-[hsl(190_26%_13%)] dark:supports-[backdrop-filter]:bg-[hsl(190_26%_13%)] lg:px-7'
            "
            :style="janela ? undefined : posicao"
            data-teste="barra-de-acoes"
        >
            <TooltipProvider :delay-duration="150">
                <div
                    class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end"
                    :class="janela ? '' : 'mx-auto max-w-6xl md:px-4'"
                >
                    <div class="sm:mr-auto">
                        <slot name="inicio" />
                    </div>
                    <slot name="acoes" />
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <span class="inline-flex" tabindex="-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="h-8 w-full sm:w-auto"
                                    :disabled="desativados"
                                    data-teste="descartar"
                                    @click="$emit('descartar')"
                                    >Descartar</Button
                                >
                            </span>
                        </TooltipTrigger>
                        <TooltipContent class="max-w-xs px-3 py-2 text-sm">{{
                            dicaDoDescartar
                        }}</TooltipContent>
                    </Tooltip>
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <span class="inline-flex" tabindex="-1">
                                <Button
                                    :type="tipoDoSalvar"
                                    variant="default"
                                    class="h-8 w-full sm:w-auto"
                                    :disabled="desativados"
                                    :form="janela ? formulario : idDoFormulario"
                                    data-guia="salvar"
                                    data-teste="salvar"
                                    @click="aoSalvar"
                                >
                                    {{ processando ? 'Salvando…' : 'Salvar' }}
                                </Button>
                            </span>
                        </TooltipTrigger>
                        <TooltipContent class="max-w-xs px-3 py-2 text-sm">{{
                            dicaDoSalvar
                        }}</TooltipContent>
                    </Tooltip>
                </div>
            </TooltipProvider>
        </div>
    </Teleport>
</template>
