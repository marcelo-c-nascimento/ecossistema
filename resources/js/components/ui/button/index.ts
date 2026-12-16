import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Button } from "./Button.vue"

/**
 * Medidas e variantes iguais às do Encorpus (a família MarkCel), com as cores da ficha de tema.
 * "brand" (gradiente da cor da marca) é a ação principal de cada tela.
 */
export const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium ring-offset-background transition-all duration-150 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 aria-disabled:cursor-not-allowed aria-disabled:opacity-50 aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 shrink-0 [&_svg]:shrink-0",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground shadow-xs hover:bg-primary/90 aria-disabled:hover:bg-primary",
        brand:
          "bg-gradient-brand text-(--gradient-brand-foreground) shadow-sm hover:brightness-[1.08] aria-disabled:hover:brightness-100",
        soft:
          "bg-primary-soft text-primary hover:bg-primary-soft/60 aria-disabled:hover:bg-primary-soft",
        secondary:
          "bg-secondary text-secondary-foreground hover:bg-secondary/70 aria-disabled:hover:bg-secondary",
        accent:
          "bg-accent text-accent-foreground hover:bg-accent/70 aria-disabled:hover:bg-accent",
        destructive:
          "bg-destructive text-destructive-foreground shadow-xs hover:bg-destructive/90 focus-visible:ring-destructive aria-disabled:hover:bg-destructive",
        outline:
          "border border-input bg-card text-foreground shadow-xs hover:bg-muted hover:text-foreground aria-disabled:hover:bg-card",
        ghost:
          "text-foreground hover:bg-muted hover:text-foreground aria-disabled:hover:bg-transparent",
        link: "text-primary underline-offset-4 hover:underline aria-disabled:hover:no-underline",
      },
      size: {
        "default": "h-10 px-4 py-2",
        "sm": "h-9 rounded-md px-3",
        "xs": "h-8 rounded-md px-2.5 text-[13px]",
        "lg": "h-11 rounded-lg px-6",
        "icon": "size-10",
        "icon-sm": "size-8 rounded-md [&_svg:not([class*='size-'])]:size-[15px]",
        "icon-lg": "size-11",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  },
)
export type ButtonVariants = VariantProps<typeof buttonVariants>
