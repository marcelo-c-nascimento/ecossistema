import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Badge } from "./Badge.vue"

/**
 * Selos iguais aos do Encorpus (a mesma pílula, com as cores da ficha de tema): fundo suave e
 * texto na cor forte correspondente. Sem as cores das áreas, que são do Encorpus.
 */
export const badgeVariants = cva(
  "inline-flex w-fit max-w-full shrink-0 items-center gap-1.5 overflow-hidden rounded-full sm:whitespace-nowrap [overflow-wrap:anywhere] border px-2.5 py-0.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 [&>svg]:pointer-events-none [&>svg]:size-3",
  {
    variants: {
      variant: {
        default: "border-transparent bg-primary text-primary-foreground",
        soft: "border-primary/20 bg-primary-soft text-primary",
        secondary: "border-border bg-muted text-muted-foreground",
        outline: "border-border text-foreground",
        destructive: "border-transparent bg-destructive text-destructive-foreground",
        success: "border-money-income/25 bg-money-income-soft text-money-income",
        danger: "border-money-expense/25 bg-money-expense-soft text-money-expense",
        neutral: "border-money-neutral/25 bg-money-neutral-soft text-money-neutral",
        warning: "border-aviso/25 bg-aviso-suave text-aviso",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  },
)
export type BadgeVariants = VariantProps<typeof badgeVariants>
