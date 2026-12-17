import { describe, expect, it } from 'vitest';
import {
    abreNoVisualizador,
    enderecoParaBaixar,
    tipoDoArquivo,
} from '@/lib/arquivos';

describe('tipoDoArquivo', () => {
    it('uses the mime type when there is one', () => {
        expect(tipoDoArquivo({ nome: 'x', mime: 'application/pdf' })).toBe(
            'pdf',
        );
        expect(tipoDoArquivo({ mime: 'image/jpeg' })).toBe('imagem');
        expect(tipoDoArquivo({ mime: 'audio/ogg; codecs=opus' })).toBe('audio');
        expect(tipoDoArquivo({ mime: 'video/mp4' })).toBe('video');
    });

    it('falls back to the file extension', () => {
        expect(tipoDoArquivo({ nome: 'Laudo.PDF' })).toBe('pdf');
        expect(tipoDoArquivo({ nome: 'foto.webp' })).toBe('imagem');
        expect(tipoDoArquivo({ nome: 'planilha.xlsx' })).toBe('outro');
        expect(tipoDoArquivo({ nome: 'sem-extensao' })).toBe('outro');
    });

    it('never shows svg or html in the viewer', () => {
        expect(abreNoVisualizador({ mime: 'image/svg+xml' })).toBe(false);
        expect(abreNoVisualizador({ nome: 'desenho.svg' })).toBe(false);
        expect(abreNoVisualizador({ mime: 'text/html' })).toBe(false);
    });
});

describe('enderecoParaBaixar', () => {
    it('adds baixar=1 to the same link, keeping the signature', () => {
        expect(
            enderecoParaBaixar({
                url: '/suporte/arquivos/3?expires=1&signature=abc',
                nome: 'a.pdf',
            }),
        ).toBe('/suporte/arquivos/3?expires=1&signature=abc&baixar=1');
        expect(
            enderecoParaBaixar({
                url: '/servicos/suporte/arquivos/3',
                nome: 'a',
            }),
        ).toBe('/servicos/suporte/arquivos/3?baixar=1');
    });

    it('uses the download link the server already sent', () => {
        expect(
            enderecoParaBaixar({
                url: '/midia/1?s=1',
                baixar: '/midia/1?b',
                nome: 'a',
            }),
        ).toBe('/midia/1?b');
        expect(
            enderecoParaBaixar({ url: '/midia/1?baixar=1', nome: 'a' }),
        ).toBe('/midia/1?baixar=1');
    });
});
