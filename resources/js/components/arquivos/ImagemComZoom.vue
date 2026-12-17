<script setup lang="ts">
import { Maximize, ZoomIn, ZoomOut } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { useZoomDaImagem } from '@/composables/useZoomDaImagem';

/**
 * A imagem do visualizador, com zoom (botões, roda do mouse, teclado +/-/0, duplo clique) e,
 * com zoom, a "mão" para arrastar (mouse ou dedo). Volta ao ajustado ao trocar de imagem.
 * Os atributos de quem usa (alt extra, data-*) vão para o <img>.
 */
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    src: string;
    alt: string;
}>();

const area = ref<HTMLElement | null>(null);
const imagem = ref<HTMLImageElement | null>(null);

const {
    estilo,
    porcentagem,
    comZoom,
    arrastando,
    podeAumentar,
    podeDiminuir,
    aumentar,
    diminuir,
    ajustar,
    prender,
    aoRolar,
    aoDuploClique,
    aoApertar,
    aoMover,
    aoSoltar,
    aoTeclar,
} = useZoomDaImagem(() => {
    const retangulo = area.value?.getBoundingClientRect();

    return {
        area: {
            left: retangulo?.left ?? 0,
            top: retangulo?.top ?? 0,
            width: retangulo?.width ?? 0,
            height: retangulo?.height ?? 0,
        },
        imagem: {
            width: imagem.value?.offsetWidth ?? 0,
            height: imagem.value?.offsetHeight ?? 0,
        },
    };
});

watch(() => props.src, ajustar);

function apertar(evento: PointerEvent): void {
    if (aoApertar(evento)) {
        area.value?.setPointerCapture?.(evento.pointerId);
        evento.preventDefault();
    }
}

function teclar(evento: KeyboardEvent): void {
    const alvo = evento.target as HTMLElement | null;

    if (
        evento.defaultPrevented ||
        alvo?.isContentEditable ||
        ['INPUT', 'TEXTAREA', 'SELECT'].includes(alvo?.tagName ?? '')
    ) {
        return;
    }

    if (aoTeclar(evento)) {
        evento.preventDefault();
    }
}

onMounted(() => {
    document.addEventListener('keydown', teclar);
    window.addEventListener('resize', prender);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', teclar);
    window.removeEventListener('resize', prender);
});
</script>

<template>
    <div class="relative size-full min-h-0">
        <div
            ref="area"
            class="flex size-full touch-none items-center justify-center overflow-hidden select-none"
            :class="
                comZoom
                    ? arrastando
                        ? 'cursor-grabbing'
                        : 'cursor-grab'
                    : 'cursor-zoom-in'
            "
            @wheel.prevent="aoRolar"
            @dblclick="aoDuploClique"
            @pointerdown="apertar"
            @pointermove="aoMover"
            @pointerup="aoSoltar"
            @pointercancel="aoSoltar"
            @lostpointercapture="aoSoltar"
        >
            <img
                ref="imagem"
                v-bind="$attrs"
                :src="src"
                :alt="alt"
                draggable="false"
                class="max-h-full max-w-full origin-center object-contain"
                :style="estilo"
                @load="ajustar"
            />
        </div>

        <div
            role="toolbar"
            aria-label="Zoom da imagem"
            class="absolute right-2 bottom-2 flex items-center gap-0.5 rounded-md border bg-background/90 p-0.5 shadow-sm"
        >
            <Button
                variant="ghost"
                size="icon-sm"
                aria-label="Diminuir"
                title="Diminuir (-)"
                :disabled="!podeDiminuir"
                @click="diminuir"
                ><ZoomOut
            /></Button>
            <span
                class="min-w-12 text-center text-xs text-muted-foreground tabular-nums"
                aria-live="polite"
                title="Zoom em relação ao tamanho ajustado à tela"
                >{{ porcentagem }}%</span
            >
            <Button
                variant="ghost"
                size="icon-sm"
                aria-label="Aumentar"
                title="Aumentar (+)"
                :disabled="!podeAumentar"
                @click="aumentar"
                ><ZoomIn
            /></Button>
            <Button
                variant="ghost"
                size="icon-sm"
                aria-label="Ajustar à tela"
                title="Ajustar à tela (0)"
                :disabled="!comZoom"
                @click="ajustar"
                ><Maximize
            /></Button>
        </div>
    </div>
</template>
