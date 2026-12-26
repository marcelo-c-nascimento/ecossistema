<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { DialogClose } from "reka-ui"
import { onBeforeUnmount, onMounted, ref } from "vue"
import { cn } from "@/lib/utils"
import { Button } from '@/components/ui/button'

const props = withDefaults(defineProps<{
  class?: HTMLAttributes["class"]
  showCloseButton?: boolean
}>(), {
  showCloseButton: false,
})

// A altura do rodapé vai para a janela (scroll-padding-bottom): o campo que recebe o foco nunca
// fica escondido atrás dele.
const elemento = ref<HTMLElement | null>(null)
let observador: ResizeObserver | null = null

onMounted(() => {
  const janela = elemento.value?.closest<HTMLElement>('[role="dialog"]')

  if (!elemento.value || !janela || typeof ResizeObserver === 'undefined') {
    return
  }

  observador = new ResizeObserver(() => janela.style.setProperty('--rodape-da-janela', `${elemento.value?.offsetHeight ?? 0}px`))
  observador.observe(elemento.value)
})

onBeforeUnmount(() => observador?.disconnect())
</script>

<!-- Fixa no rodapé da janela (sticky): a barra de ações sempre à vista; o miolo rola por cima. A
     faixa de fundo em cima (before:) cobre o miolo que rola sem ocupar espaço. -->
<template>
  <div
    ref="elemento"
    data-slot="dialog-footer"
    :class="cn('sticky bottom-0 z-10 -mx-[var(--dialogo-p,1.5rem)] flex flex-col-reverse gap-2 bg-background px-[var(--dialogo-p,1.5rem)] pb-[var(--dialogo-p,1.5rem)] before:pointer-events-none before:absolute before:inset-x-0 before:bottom-full before:h-3 before:bg-background sm:flex-row sm:justify-end', props.class)"
  >
    <slot />
    <DialogClose v-if="showCloseButton" as-child>
      <Button variant="outline">
        Fechar
      </Button>
    </DialogClose>
  </div>
</template>
