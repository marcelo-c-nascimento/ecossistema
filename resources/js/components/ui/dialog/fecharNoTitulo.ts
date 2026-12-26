import type { InjectionKey } from 'vue';

/** O DialogContent diz ao DialogHeader se mostra o X (o título fixo leva o X). */
export const FECHAR_NO_TITULO: InjectionKey<boolean> = Symbol('fechar-no-titulo');
