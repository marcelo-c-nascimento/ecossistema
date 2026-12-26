<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { DialogClose } from "reka-ui"
import { cn } from "@/lib/utils"
import { Button } from '@/components/ui/button'

const props = withDefaults(defineProps<{
  class?: HTMLAttributes["class"]
  showCloseButton?: boolean
}>(), {
  showCloseButton: false,
})
</script>

<!-- Fixa no rodapé da janela (sticky): a barra de ações sempre à vista; o miolo rola por cima. -->
<template>
  <div
    data-slot="dialog-footer"
    :class="cn('sticky bottom-0 z-10 -mx-[var(--dialogo-p,1.5rem)] flex flex-col-reverse gap-2 bg-background px-[var(--dialogo-p,1.5rem)] -mt-3 pt-3 pb-[var(--dialogo-p,1.5rem)] sm:flex-row sm:justify-end', props.class)"
  >
    <slot />
    <DialogClose v-if="showCloseButton" as-child>
      <Button variant="outline">
        Fechar
      </Button>
    </DialogClose>
  </div>
</template>
