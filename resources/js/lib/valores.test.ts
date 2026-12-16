import { describe, expect, it } from 'vitest';
import {
    copiaDoValor,
    resumoDoValor,
    textoDaOrigem,
    valorVazio,
} from '@/lib/valores';

describe('configurable item values', () => {
    it('summarises each kind of value in one line', () => {
        expect(
            resumoDoValor('termo', { singular: 'cliente', plural: 'clientes' }),
        ).toBe('cliente / clientes');
        expect(resumoDoValor('liga_desliga', true)).toBe('Ligado');
        expect(resumoDoValor('liga_desliga', false)).toBe('Desligado');
        expect(resumoDoValor('lista', ['a', 'b'])).toBe('2 itens: a · b');
        expect(resumoDoValor('lista', [])).toBe('(lista vazia)');
        expect(resumoDoValor('texto', '')).toBe('(vazio)');
    });

    it('starts empty values and copies without sharing references', () => {
        expect(valorVazio('termo')).toEqual({ singular: '', plural: '' });
        const original = ['x'];
        const copia = copiaDoValor('lista', original) as string[];
        copia.push('y');
        expect(original).toEqual(['x']);
        expect(copiaDoValor('texto', null)).toBe('');
    });

    it('names where the effective value comes from', () => {
        expect(textoDaOrigem('area', 'Área A')).toBe('Da área Área A');
        expect(textoDaOrigem('padrao', null)).toBe('Padrão do item');
        expect(textoDaOrigem('empresa', null)).toBe('Ajustado na empresa');
    });
});
