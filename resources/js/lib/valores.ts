import type {
    EspecieDoItem,
    OrigemDoValor,
    Termo,
    ValorDoItem,
} from '@/types/ecossistema';

/** O nome de cada espécie de item, como aparece nas telas. */
export const ROTULO_DA_ESPECIE: Record<EspecieDoItem, string> = {
    termo: 'Termo (singular e plural)',
    texto: 'Texto',
    lista: 'Lista',
    liga_desliga: 'Liga/desliga',
};

export function ehTermo(valor: ValorDoItem): valor is Termo {
    return (
        typeof valor === 'object' &&
        valor !== null &&
        !Array.isArray(valor) &&
        'singular' in valor
    );
}

/** O valor em uma linha curta, para as listas. */
export function resumoDoValor(
    especie: EspecieDoItem,
    valor: ValorDoItem,
): string {
    switch (especie) {
        case 'termo':
            return ehTermo(valor) && (valor.singular || valor.plural)
                ? `${valor.singular} / ${valor.plural}`
                : '(vazio)';
        case 'liga_desliga':
            return valor === true ? 'Ligado' : 'Desligado';
        case 'lista': {
            const itens = Array.isArray(valor) ? valor : [];

            return itens.length
                ? `${itens.length} ${itens.length === 1 ? 'item' : 'itens'}: ${itens.join(' · ')}`
                : '(lista vazia)';
        }
        default:
            return typeof valor === 'string' && valor.trim() !== ''
                ? valor
                : '(vazio)';
    }
}

/** Um valor vazio da espécie (o ponto de partida de um item novo). */
export function valorVazio(especie: EspecieDoItem): ValorDoItem {
    switch (especie) {
        case 'termo':
            return { singular: '', plural: '' };
        case 'lista':
            return [];
        case 'liga_desliga':
            return false;
        default:
            return '';
    }
}

/** Uma cópia do valor para editar sem mexer no que está na tela. */
export function copiaDoValor(
    especie: EspecieDoItem,
    valor: ValorDoItem,
): ValorDoItem {
    if (valor === null || valor === undefined) {
        return valorVazio(especie);
    }

    if (Array.isArray(valor)) {
        return [...valor];
    }

    if (ehTermo(valor)) {
        return { ...valor };
    }

    return valor;
}

/** De onde vem o valor que vale, em palavras. */
export function textoDaOrigem(
    origem: OrigemDoValor,
    origemNome: string | null,
): string {
    switch (origem) {
        case 'empresa':
            return 'Ajustado na empresa';
        case 'area':
            return origemNome ? `Da área ${origemNome}` : 'Da área';
        case 'tipo':
            return 'Do tipo de empresa';
        default:
            return 'Padrão do item';
    }
}
