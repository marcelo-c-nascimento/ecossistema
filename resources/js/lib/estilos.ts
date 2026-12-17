import { cn } from '@/lib/utils';

/** Classes dos campos nativos (select, textarea), iguais às do componente Input. */
export const classeDoCampo =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-1.5 text-base shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive md:text-sm dark:bg-input/30';

/**
 * O select com a mesma altura e o mesmo fundo do componente Input (e do botão padrão, h-10): na
 * mesma linha, os três ficam alinhados.
 */
export const classeDoSelect = cn(classeDoCampo, 'h-10 bg-card');

/**
 * A tabela cabe na largura da página: o texto longo quebra dentro da coluna (overflow-wrap:
 * anywhere também encolhe a largura mínima), sem rolagem horizontal; no celular, o espaço
 * entre as colunas diminui.
 */
export const classeDaTabela =
    'w-full text-left text-sm max-sm:table-fixed [&_td]:[overflow-wrap:anywhere] [&_th]:[overflow-wrap:anywhere] [&_th]:px-3 sm:[&_th]:px-5 [&_th]:py-2.5 [&_th]:text-xs [&_th]:font-semibold [&_th]:tracking-wide [&_th]:text-muted-foreground [&_th]:uppercase [&_td]:px-3 sm:[&_td]:px-5 [&_td]:py-3 [&_tbody_tr]:border-t [&_tbody_tr]:border-border';

export function dataEHora(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString('pt-BR', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
}
