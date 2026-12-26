<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { X } from "@lucide/vue"
import { DialogClose } from "reka-ui"
import { inject } from "vue"
import { cn } from "@/lib/utils"
import { FECHAR_NO_TITULO } from "./fecharNoTitulo"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()

// Fixo no alto da janela (sticky), com o X: o miolo rola por baixo dele.
const comFechar = inject(FECHAR_NO_TITULO, false)
</script>

<template>
  <div
    data-slot="dialog-header"
    :class="
      cn(
        'sticky top-0 z-10 -mx-[var(--dialogo-p,1.5rem)] flex flex-col gap-2 bg-background px-[var(--dialogo-p,1.5rem)] pt-[var(--dialogo-p,1.5rem)] pb-2 -mb-2 text-center sm:text-left',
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
