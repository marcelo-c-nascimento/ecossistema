<script setup lang="ts">
import type { DialogContentEmits, DialogContentProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { X } from "@lucide/vue"
import { reactiveOmit } from "@vueuse/core"
import { provide } from "vue"
import {
  DialogClose,
  DialogContent,
  DialogPortal,
  useForwardPropsEmits,
} from "reka-ui"
import { useCamadaNoTopo } from "@/composables/useCamadaNoTopo"
import { cn } from "@/lib/utils"
import DialogOverlay from "./DialogOverlay.vue"
import { FECHAR_NO_TITULO } from "./fecharNoTitulo"

defineOptions({
  inheritAttrs: false,
})

const props = withDefaults(defineProps<DialogContentProps & { class?: HTMLAttributes["class"], showCloseButton?: boolean }>(), {
  showCloseButton: true,
})
const emits = defineEmits<DialogContentEmits>()

const delegatedProps = reactiveOmit(props, "class")

const forwarded = useForwardPropsEmits(delegatedProps, emits)

const camada = useCamadaNoTopo()

// O X vai para dentro do título fixo (DialogHeader), para não sumir ao rolar o miolo.
provide(FECHAR_NO_TITULO, props.showCloseButton)

// Com o X no alto, ele seria o primeiro a receber o foco ao abrir: o foco vai para o primeiro
// campo ou botão do miolo (como antes), e para o X só se não houver outro. Quem trata o foco por
// conta própria (preventDefault no open-auto-focus) continua mandando.
const FOCAVEIS = 'button:not([disabled]), [href], input:not([disabled]):not([type=hidden]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

function focoAoAbrir(evento: Event): void {
  if (evento.defaultPrevented) {
    return
  }

  const janela = evento.target as HTMLElement | null
  const primeiro = [...(janela?.querySelectorAll<HTMLElement>(FOCAVEIS) ?? [])].find(
    (el) =>
      el.dataset.slot !== 'dialog-header-close' &&
      el.closest('[hidden], [inert], [aria-hidden=true]') === null &&
      getComputedStyle(el).visibility !== 'hidden' &&
      getComputedStyle(el).display !== 'none',
  )

  if (primeiro) {
    evento.preventDefault()
    primeiro.focus({ preventScroll: true })
  }
}
</script>

<template>
  <DialogPortal :key="camada">
    <DialogOverlay />
    <DialogContent
      data-slot="dialog-content"
      v-bind="{ ...$attrs, ...forwarded }"
      :class="
        cn(
          // Só o miolo rola: o título (DialogHeader) fica fixo no alto e a barra (DialogFooter) no
          // rodapé, com o espaço da janela (--dialogo-p) dentro deles.
          'bg-background data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 fixed top-[50%] left-[50%] z-50 flex flex-col w-full max-h-[calc(100dvh-2rem)] overflow-y-auto overflow-x-hidden [&>*]:min-w-0 max-w-[calc(100%-2rem)] translate-x-[-50%] translate-y-[-50%] gap-4 rounded-lg border [--dialogo-p:1.5rem] p-[var(--dialogo-p)] has-[[data-slot=dialog-header]]:pt-0 has-[[data-slot=dialog-footer]]:pb-0 [scroll-padding-top:var(--cabecalho-da-janela,0px)] [scroll-padding-bottom:var(--rodape-da-janela,0px)] [&:has([data-slot=dialog-header])>[data-slot=dialog-close]]:hidden shadow-lg duration-200 sm:max-w-lg',
          props.class,
        )"
      @open-auto-focus="focoAoAbrir"
    >
      <slot />

      <DialogClose
        v-if="showCloseButton"
        data-slot="dialog-close"
        class="ring-offset-background focus:ring-ring data-[state=open]:bg-accent data-[state=open]:text-muted-foreground absolute top-4 right-4 rounded-xs opacity-70 transition-opacity hover:opacity-100 focus:ring-2 focus:ring-offset-2 focus:outline-hidden disabled:pointer-events-none [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4"
      >
        <X />
        <span class="sr-only">Fechar</span>
      </DialogClose>
    </DialogContent>
  </DialogPortal>
</template>
