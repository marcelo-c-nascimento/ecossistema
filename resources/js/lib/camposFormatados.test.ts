import { describe, expect, it } from 'vitest';
import type { Agora } from './camposFormatados';
import {
    agoraNoFuso,
    completarAoSair,
    dataParaATela,
    digitosDoTelefone,
    instrucaoDoCampo,
    interpretarAoDigitar,
    posicaoDepoisDosDigitos,
    tamanhoNaTela,
    telefoneInternacional,
} from './camposFormatados';

const AGORA: Agora = {
    ano: '2026',
    mes: '12',
    dia: '02',
    hora: '14',
    minuto: '37',
    segundo: '09',
};

describe('datas: a tela e o valor do servidor', () => {
    it('mostra o valor do servidor no formato brasileiro', () => {
        expect(dataParaATela('2026-01-05', 'data')).toBe('05/01/2026');
        expect(dataParaATela('2026-01-05T08:30', 'data-e-hora')).toBe(
            '05/01/2026 08:30',
        );
        expect(dataParaATela('08:30', 'hora')).toBe('08:30');
        expect(dataParaATela('2026-03', 'mes')).toBe('03/2026');
        expect(dataParaATela(null, 'data')).toBe('');
    });

    it('o ano tem no máximo 4 dígitos e nada passa do fim', () => {
        expect(interpretarAoDigitar('050120261', 'data').texto).toBe(
            '05/01/2026',
        );
        expect(interpretarAoDigitar('05/01/202699', 'data').valor).toBe(
            '2026-01-05',
        );
        expect(tamanhoNaTela('data')).toBe(10);
        expect(tamanhoNaTela('data-e-hora')).toBe(16);
        expect(instrucaoDoCampo('data-e-hora')).toBe('DD/MM/AAAA HH:MM');
    });

    it('enquanto digita, o valor só existe com a data completa e válida', () => {
        expect(interpretarAoDigitar('0501', 'data')).toEqual({
            texto: '05/01',
            valor: '',
            valido: false,
        });
        expect(interpretarAoDigitar('31022026', 'data').valido).toBe(false);
        expect(interpretarAoDigitar('', 'data')).toEqual({
            texto: '',
            valor: '',
            valido: true,
        });
        // O separador digitado fecha a parte: "5/" não junta o dia com o mês.
        expect(interpretarAoDigitar('5/1', 'data').texto).toBe('5/1');
        expect(interpretarAoDigitar('05/', 'data').texto).toBe('05/');
    });

    it('aceita o valor do servidor digitado ou colado', () => {
        expect(interpretarAoDigitar('2026-01-05', 'data').valor).toBe(
            '2026-01-05',
        );
        expect(
            interpretarAoDigitar('2026-01-05T08:30', 'data-e-hora').texto,
        ).toBe('05/01/2026 08:30');
    });

    it('ao sair, só o dia leva o mês e o ano atuais', () => {
        expect(completarAoSair('5', 'data', AGORA)).toEqual({
            texto: '05/12/2026',
            valor: '2026-12-05',
            valido: true,
        });
    });

    it('ao sair, dia e mês levam o ano atual; o ano começado, o começo do atual', () => {
        expect(completarAoSair('05/01', 'data', AGORA).valor).toBe(
            '2026-01-05',
        );
        expect(completarAoSair('05/01/27', 'data', AGORA).valor).toBe(
            '2027-01-05',
        );
        expect(completarAoSair('3', 'mes', AGORA).valor).toBe('2026-03');
    });

    it('ao sair, a data completa com só a hora leva os minutos (e os segundos) atuais', () => {
        expect(
            completarAoSair('05/01/2026 8', 'data-e-hora', AGORA).valor,
        ).toBe('2026-01-05T08:37');
        expect(
            completarAoSair('05/01/2026 8', 'data-e-hora', AGORA, true).valor,
        ).toBe('2026-01-05T08:37:09');
        expect(completarAoSair('05/01/2026', 'data-e-hora', AGORA).texto).toBe(
            '05/01/2026 14:37',
        );
        expect(completarAoSair('9', 'hora', AGORA).valor).toBe('09:37');
    });

    it('vazio continua vazio; a data que não existe fica como está, para o servidor apontar', () => {
        expect(completarAoSair('', 'data', AGORA).valor).toBe('');
        expect(completarAoSair('31/02', 'data', AGORA)).toEqual({
            texto: '31/02',
            valor: '31/02',
            valido: false,
        });
        expect(completarAoSair('29/02/2028', 'data', AGORA).valido).toBe(true);
        expect(completarAoSair('25:00', 'hora', AGORA).valido).toBe(false);
    });

    it('a data e a hora atuais vêm no fuso da empresa', () => {
        const instante = new Date('2026-12-03T01:30:00Z');

        expect(agoraNoFuso('America/Sao_Paulo', instante)).toEqual({
            ano: '2026',
            mes: '12',
            dia: '02',
            hora: '22',
            minuto: '30',
            segundo: '00',
        });
    });

    it('devolve o cursor depois do mesmo dígito', () => {
        expect(posicaoDepoisDosDigitos('05/01/2026', 3)).toBe(4);
        expect(posicaoDepoisDosDigitos('05/01/2026', 0)).toBe(0);
    });
});

describe('telefones', () => {
    it('deixa só os dígitos e corta no tamanho da máscara', () => {
        expect(digitosDoTelefone(' (11) 98765-4321 ')).toBe('11987654321');
        expect(digitosDoTelefone('119876543219999')).toBe('11987654321');
    });

    it('ignora o 0 da frente: o DDD são os dois dígitos seguintes', () => {
        expect(digitosDoTelefone('011987654321')).toBe('11987654321');
        expect(digitosDoTelefone('0')).toBe('');
    });

    it('ignora o 55 do país quando vem além dos 11 dígitos ou com o "+"', () => {
        expect(digitosDoTelefone('+55 11 98765-4321')).toBe('11987654321');
        expect(digitosDoTelefone('5541999998888')).toBe('41999998888');
        expect(digitosDoTelefone('+55 41')).toBe('41');
        expect(digitosDoTelefone('554199998888', true)).toBe('41999998888');
    });

    it('o internacional (com "+" e outro DDI) fica com o "+" e até 15 dígitos', () => {
        expect(telefoneInternacional('+1 (555) 123-4567')).toBe('+15551234567');
        expect(telefoneInternacional('+49 1512 3456 78901234')).toBe(
            '+491512345678901',
        );
        expect(telefoneInternacional('+55 41 99999-8888')).toBeNull();
        expect(telefoneInternacional('41 99999-8888')).toBeNull();
    });

    it('o número de 8 dígitos que começa com 9 ganha outro 9, só ao completar', () => {
        expect(digitosDoTelefone('1187654321', true)).toBe('1187654321');
        expect(digitosDoTelefone('1198765432', true)).toBe('11998765432');
        expect(digitosDoTelefone('011 9876-5432', true)).toBe('11998765432');
        expect(digitosDoTelefone('1198765432')).toBe('1198765432');
        expect(digitosDoTelefone('4133334444', true)).toBe('4133334444');
    });
});

/** O código das telas (sem o próprio campo), para conferir que todo campo de data e telefone o usa. */
const telas = import.meta.glob<string>(
    [
        '/resources/js/**/*.vue',
        '!/resources/js/components/base/CampoFormatado.vue',
    ],
    { query: '?raw', import: 'default', eager: true },
);

describe('todo campo de data, hora e telefone usa o CampoFormatado', () => {
    it('nenhuma tela usa o campo nativo de data, hora, mês ou telefone', () => {
        const problemas = Object.entries(telas).flatMap(([caminho, conteudo]) =>
            /\btype="(date|time|month|datetime-local|week|tel)"/.test(conteudo)
                ? [caminho]
                : [],
        );

        expect(problemas).toEqual([]);
        expect(Object.keys(telas).length).toBeGreaterThan(50);
    });
});
