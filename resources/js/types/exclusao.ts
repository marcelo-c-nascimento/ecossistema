import type { PassoDaAtivacao } from '@/types/ecossistema';

/** Um passo da exclusão (apagar num sistema), com o sistema chamado. */
export type PassoDaExclusao = Omit<PassoDaAtivacao, 'situacao'> & {
    sistema: string;
    situacao: PassoDaAtivacao['situacao'];
};

/** Uma exclusão da empresa inteira ou de um sistema dela (os passos por sistema). */
export type Exclusao = {
    id: number;
    alvo: 'empresa' | 'contratacao';
    contratacaoId: number | null;
    descricao: string;
    situacao: 'em_andamento' | 'feita' | 'falhou' | 'substituida';
    iniciadaEm: string;
    terminadaEm: string | null;
    podeTentarDeNovo: boolean;
    passos: PassoDaExclusao[];
};

/** O que será apagado em cada sistema (só contagens). */
export type PreviaDaExclusao = {
    empresa: { nome: string; codigo: string };
    alvo: string | null;
    passos: {
        chave: string;
        sistema: string;
        nome: string;
        itens: { descricao: string; quantidade: number | null }[];
        erro: string | null;
    }[];
    soNoEcossistema: string[];
};
