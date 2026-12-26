<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { X } from "@lucide/vue"
import { DialogClose } from "reka-ui"
import { inject, onBeforeUnmount, onMounted, ref } from "vue"
import { cn } from "@/lib/utils"
import { FECHAR_NO_TITULO } from "./fecharNoTitulo"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()

// Fixo no alto da janela (sticky), com o X: o miolo rola por baixo dele.
const comFechar = inject(FECHAR_NO_TITULO, false)

// A altura do cabeçalho vai para a janela (scroll-padding-top): o campo que recebe o foco nunca
// fica escondido atrás dele.
const elemento = ref<HTMLElement | null>(null)
let observador: ResizeObserver | null = null

onMounted(() => {
  const janela = elemento.value?.closest<HTMLElement>('[role="dialog"]')

  if (!elemento.value || !janela || typeof ResizeObserver === 'undefined') {
    return
  }

  observador = new ResizeObserver(() => janela.style.setProperty('--cabecalho-da-janela', `${elemento.value?.offsetHeight ?? 0}px`))
  observador.observe(elemento.value)
})

onBeforeUnmount(() => observador?.disconnect())
</script>

<template>
  <!-- A faixa de fundo embaixo (after:) cobre o miolo que rola sem ocupar espaço: com margem, ela
       empurrava o miolo para baixo do cabeçalho quando o formulário em volta tinha espaçamento. -->
  <div
    ref="elemento"
    data-slot="dialog-header"
    :class="
      cn(
        'sticky top-0 z-10 -mx-[var(--dialogo-p,1.5rem)] flex flex-col gap-2 bg-background px-[var(--dialogo-p,1.5rem)] pt-[var(--dialogo-p,1.5rem)] text-center after:pointer-events-none after:absolute after:inset-x-0 after:top-full after:h-2 after:bg-background sm:text-left',
        comFechar && 'pr-12',
        props.class,
      )
    "
  >
    <slot />
    <DialogClose
      v-if="comFechar"
      data-slot="dialog-header-close"
      class="ring-offset-background focus:ring-ring data-[state=open]:bg-accent data-[state=open]:text-muted-foreground absolute top-4 right-4 rounded-xs opacity-70 transition-opacity hover:opacity-100 focus:ring-2 focus:ring-offset-2 focus:outline-hidden disabled:pointer-events-none [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4"
    >
      <X />
      <span class="sr-only">Fechar</span>
    </DialogClose>
  </div>
</template>
