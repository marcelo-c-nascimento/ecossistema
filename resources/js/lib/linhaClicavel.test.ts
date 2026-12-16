import { afterEach, describe, expect, it, vi } from 'vitest';
import { cliqueNaLinha } from './linhaClicavel';

type Falso = {
    closest: (seletor: string) => Falso | null;
    contains: (outro: Falso) => boolean;
};

/** Uma linha com um link dentro, sem DOM: só o que o cliqueNaLinha usa. */
function linhaComLink(): { linha: Falso; link: Falso; celula: Falso } {
    const linha: Falso = {
        closest: () => null,
        contains: (outro) => outro === link || outro === celula,
    };
    const link: Falso = { closest: () => link, contains: () => false };
    const celula: Falso = { closest: () => null, contains: () => false };

    return { linha, link, celula };
}

function clique(linha: Falso, alvo: Falso): MouseEvent {
    return { currentTarget: linha, target: alvo } as unknown as MouseEvent;
}

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('cliqueNaLinha', () => {
    it('runs the action when a plain cell of the row is clicked', () => {
        const { linha, celula } = linhaComLink();
        const acao = vi.fn();

        cliqueNaLinha(clique(linha, celula), acao);

        expect(acao).toHaveBeenCalledOnce();
    });

    it('ignores clicks on a link or button inside the row so it does not fire twice', () => {
        const { linha, link } = linhaComLink();
        const acao = vi.fn();

        cliqueNaLinha(clique(linha, link), acao);

        expect(acao).not.toHaveBeenCalled();
    });

    it('ignores the click when the user is selecting text', () => {
        vi.stubGlobal('getSelection', () => ({ toString: () => 'texto' }));
        const { linha, celula } = linhaComLink();
        const acao = vi.fn();

        cliqueNaLinha(clique(linha, celula), acao);

        expect(acao).not.toHaveBeenCalled();
    });
});
