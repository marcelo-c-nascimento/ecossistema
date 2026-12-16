/**
 * O padrão único dos campos de data, hora e telefone (`components/base/CampoFormatado.vue`),
 * o mesmo do Perennus e do Encorpus.
 *
 * Datas e horas: a tela mostra DD/MM/AAAA (e HH:MM, MM/AAAA) e o valor do formulário continua o
 * do servidor ("AAAA-MM-DD", "AAAA-MM-DDTHH:MM", "HH:MM", "AAAA-MM"). O ano tem no máximo 4
 * dígitos. Ao sair do campo, o que faltar é completado com a data e a hora atuais (no fuso da
 * empresa), na ordem: só o dia leva o mês e o ano atuais; dia e mês, o ano atual; a data com só a
 * hora, os minutos (e os segundos) atuais.
 *
 * Telefones: só os dígitos, no máximo os da máscara; um 0 na frente (o da operadora) é ignorado e
 * o DDD são os dois dígitos seguintes; o número de 8 dígitos começando com 9 ganha outro 9 na
 * frente (o celular antigo). O número internacional ("+" e outro DDI, que o servidor aceita) fica
 * com o "+" e os dígitos, até 15.
 */

export type TipoDeData = 'data' | 'data-e-hora' | 'hora' | 'mes';

export type TipoDeTelefone = 'celular' | 'telefone';

export type TipoDoCampoFormatado = TipoDeData | TipoDeTelefone;

type Parte = 'dia' | 'mes' | 'ano' | 'hora' | 'minuto' | 'segundo';

/** A data e a hora atuais, em texto com os zeros à esquerda ("2026", "03", "09"...). */
export type Agora = Record<Parte, string>;

const TAMANHO: Record<Parte, number> = {
    dia: 2,
    mes: 2,
    ano: 4,
    hora: 2,
    minuto: 2,
    segundo: 2,
};

/** O separador que vem antes de cada parte, na tela. */
const SEPARADOR_ANTES: Record<Parte, string> = {
    dia: '',
    mes: '/',
    ano: '/',
    hora: ' ',
    minuto: ':',
    segundo: ':',
};

export function ehTipoDeData(tipo: TipoDoCampoFormatado): tipo is TipoDeData {
    return ['data', 'data-e-hora', 'hora', 'mes'].includes(tipo);
}

/** As partes do campo, na ordem da tela. */
export function partesDoTipo(tipo: TipoDeData, segundos = false): Parte[] {
    const hora: Parte[] = segundos
        ? ['hora', 'minuto', 'segundo']
        : ['hora', 'minuto'];

    switch (tipo) {
        case 'data':
            return ['dia', 'mes', 'ano'];
        case 'data-e-hora':
            return ['dia', 'mes', 'ano', ...hora];
        case 'hora':
            return hora;
        case 'mes':
            return ['mes', 'ano'];
    }
}

/** O número máximo de caracteres na tela ("DD/MM/AAAA HH:MM" tem 16). */
export function tamanhoNaTela(tipo: TipoDeData, segundos = false): number {
    return partesDoTipo(tipo, segundos).reduce(
        (total, parte, indice) =>
            total +
            TAMANHO[parte] +
            (indice > 0 ? SEPARADOR_ANTES[parte].length : 0),
        0,
    );
}

/** O que a pessoa vê quando o campo está vazio. */
export function instrucaoDoCampo(tipo: TipoDeData, segundos = false): string {
    const nomes: Record<Parte, string> = {
        dia: 'DD',
        mes: 'MM',
        ano: 'AAAA',
        hora: 'HH',
        minuto: 'MM',
        segundo: 'SS',
    };

    return partesDoTipo(tipo, segundos)
        .map((parte, indice) =>
            indice > 0 ? SEPARADOR_ANTES[parte] + nomes[parte] : nomes[parte],
        )
        .join('');
}

/**
 * O valor do servidor ("2026-01-05", "2026-01-05T14:30", "14:30", "2026-01") nas partes do campo,
 * ou null se não for um desses formatos.
 */
function partesDoValor(
    valor: string,
    tipo: TipoDeData,
    segundos: boolean,
): string[] | null {
    const texto = valor.trim();
    const iso =
        /^(\d{4})-(\d{2})(?:-(\d{2}))?(?:[T ](\d{2}):(\d{2})(?::(\d{2}))?)?$/.exec(
            texto,
        );
    const soHora = /^(\d{2}):(\d{2})(?::(\d{2}))?$/.exec(texto);
    const encontradas: Partial<Record<Parte, string>> = {};

    if (iso) {
        [
            ,
            encontradas.ano,
            encontradas.mes,
            encontradas.dia,
            encontradas.hora,
            encontradas.minuto,
            encontradas.segundo,
        ] = iso;
    } else if (soHora) {
        [, encontradas.hora, encontradas.minuto, encontradas.segundo] = soHora;
    } else {
        return null;
    }

    const partes = partesDoTipo(tipo, segundos);
    // "2026-01" não é uma data (falta o dia) e "14:30" não é um mês; na data e hora, a hora pode
    // faltar ("2026-01-05" fica só com a data, e sair do campo completa a hora).
    const opcionais: Parte[] =
        tipo === 'data-e-hora' ? ['hora', 'minuto', 'segundo'] : ['segundo'];

    if (
        partes.some(
            (parte) => !opcionais.includes(parte) && !encontradas[parte],
        )
    ) {
        return null;
    }

    const resultado = partes.map((parte) => encontradas[parte] ?? '');

    while (resultado.length > 0 && resultado[resultado.length - 1] === '') {
        resultado.pop();
    }

    return resultado;
}

/**
 * O texto digitado (ou colado) nas partes do campo, na ordem da tela. Cada parte recebe os dígitos
 * até o tamanho dela (o ano, até 4); um separador digitado (/, :, espaço, ponto, traço) fecha a
 * parte, e a última parte só existe se já tiver começado ou se a anterior foi fechada pelo
 * separador. O que passa do fim é descartado.
 */
export function analisarData(
    texto: string,
    tipo: TipoDeData,
    segundos = false,
): string[] {
    const doServidor = partesDoValor(texto, tipo, segundos);

    if (doServidor) {
        return doServidor;
    }

    const partes = partesDoTipo(tipo, segundos);
    const resultado: string[] = [];

    for (const caractere of texto) {
        if (/\d/.test(caractere)) {
            let atual = resultado.length - 1;

            if (
                atual < 0 ||
                resultado[atual].length >= TAMANHO[partes[atual]]
            ) {
                if (resultado.length >= partes.length) {
                    break;
                }

                resultado.push('');
                atual++;
            }

            resultado[atual] += caractere;
        } else if (
            /[/:.\-\sT]/.test(caractere) &&
            resultado.length > 0 &&
            resultado[resultado.length - 1] !== '' &&
            resultado.length < partes.length
        ) {
            resultado.push('');
        }
    }

    return resultado;
}

/** As partes no texto da tela: "05/01/2026 14:30". */
export function montarData(
    partesDigitadas: string[],
    tipo: TipoDeData,
    segundos = false,
): string {
    const partes = partesDoTipo(tipo, segundos);

    return partesDigitadas
        .map((valor, indice) =>
            indice > 0 ? SEPARADOR_ANTES[partes[indice]] + valor : valor,
        )
        .join('');
}

/** O texto da tela para o valor do servidor (vazio, ou o próprio texto se não for um valor). */
export function dataParaATela(
    valor: string | null | undefined,
    tipo: TipoDeData,
    segundos = false,
): string {
    if (!valor) {
        return '';
    }

    return montarData(analisarData(valor, tipo, segundos), tipo, segundos);
}

function ehBissexto(ano: number): boolean {
    return (ano % 4 === 0 && ano % 100 !== 0) || ano % 400 === 0;
}

function diasDoMes(mes: number, ano: number): number {
    return [
        31,
        ehBissexto(ano) ? 29 : 28,
        31,
        30,
        31,
        30,
        31,
        31,
        30,
        31,
        30,
        31,
    ][mes - 1];
}

/** As partes completas formam uma data e uma hora que existem? */
function partesValidas(valores: Partial<Record<Parte, string>>): boolean {
    const numero = (parte: Parte): number => Number(valores[parte]);

    if (valores.ano !== undefined && numero('ano') < 1) {
        return false;
    }

    if (
        valores.mes !== undefined &&
        (numero('mes') < 1 || numero('mes') > 12)
    ) {
        return false;
    }

    if (
        valores.dia !== undefined &&
        (numero('dia') < 1 ||
            numero('dia') > diasDoMes(numero('mes'), numero('ano')))
    ) {
        return false;
    }

    if (valores.hora !== undefined && numero('hora') > 23) {
        return false;
    }

    return ['minuto', 'segundo'].every(
        (parte) =>
            valores[parte as Parte] === undefined ||
            numero(parte as Parte) <= 59,
    );
}

/** O valor do servidor a partir das partes completas. */
function valorDasPartes(
    valores: Partial<Record<Parte, string>>,
    tipo: TipoDeData,
    segundos: boolean,
): string {
    const hora = [
        valores.hora,
        valores.minuto,
        segundos ? valores.segundo : null,
    ]
        .filter((parte) => parte !== null)
        .join(':');

    switch (tipo) {
        case 'data':
            return `${valores.ano}-${valores.mes}-${valores.dia}`;
        case 'data-e-hora':
            return `${valores.ano}-${valores.mes}-${valores.dia}T${hora}`;
        case 'hora':
            return hora;
        case 'mes':
            return `${valores.ano}-${valores.mes}`;
    }
}

export type DataInterpretada = {
    /** O texto da tela. */
    texto: string;
    /** O valor para o formulário: o do servidor quando completo e válido; '' quando vazio. */
    valor: string;
    /** Completo e válido? (vazio também conta como válido) */
    valido: boolean;
};

/**
 * Enquanto digita: o valor só existe com todas as partes completas e válidas (o formulário guarda
 * o de antes até lá); vazio é ''.
 */
export function interpretarAoDigitar(
    texto: string,
    tipo: TipoDeData,
    segundos = false,
): DataInterpretada {
    const partesDigitadas = analisarData(texto, tipo, segundos);
    const textoNaTela = montarData(partesDigitadas, tipo, segundos);

    if (partesDigitadas.every((parte) => parte === '')) {
        return { texto: '', valor: '', valido: true };
    }

    const partes = partesDoTipo(tipo, segundos);
    const completas =
        partesDigitadas.length === partes.length &&
        partesDigitadas.every(
            (parte, indice) => parte.length === TAMANHO[partes[indice]],
        );
    const valores = Object.fromEntries(
        partes.map((parte, indice) => [parte, partesDigitadas[indice]]),
    ) as Partial<Record<Parte, string>>;

    if (completas && partesValidas(valores)) {
        return {
            texto: textoNaTela,
            valor: valorDasPartes(valores, tipo, segundos),
            valido: true,
        };
    }

    return { texto: textoNaTela, valor: '', valido: false };
}

/**
 * Ao sair do campo: completa o que falta com a data e a hora atuais, na ordem. A parte começada é
 * completada com zeros à esquerda (dia "5" vira "05"); o ano começado, com o começo do ano atual
 * ("26" vira "2026"). Com uma data que não existe (31/02), o texto fica como está e o valor é o
 * próprio texto, para o servidor apontar o erro.
 */
export function completarAoSair(
    texto: string,
    tipo: TipoDeData,
    agora: Agora,
    segundos = false,
): DataInterpretada {
    const partesDigitadas = analisarData(texto, tipo, segundos);

    if (partesDigitadas.every((parte) => parte === '')) {
        return { texto: '', valor: '', valido: true };
    }

    const partes = partesDoTipo(tipo, segundos);
    const valores = Object.fromEntries(
        partes.map((parte, indice) => {
            const digitado = partesDigitadas[indice] ?? '';
            const tamanho = TAMANHO[parte];

            if (digitado === '') {
                return [parte, agora[parte]];
            }

            if (parte === 'ano') {
                return [
                    parte,
                    agora.ano.slice(0, tamanho - digitado.length) + digitado,
                ];
            }

            return [parte, digitado.padStart(tamanho, '0')];
        }),
    ) as Partial<Record<Parte, string>>;

    const completo = montarData(
        partes.map((parte) => valores[parte] ?? ''),
        tipo,
        segundos,
    );

    if (!partesValidas(valores)) {
        return {
            texto: montarData(partesDigitadas, tipo, segundos),
            valor: montarData(partesDigitadas, tipo, segundos),
            valido: false,
        };
    }

    return {
        texto: completo,
        valor: valorDasPartes(valores, tipo, segundos),
        valido: true,
    };
}

/** A data e a hora atuais no fuso dado (o da empresa); sem fuso, o do navegador. */
export function agoraNoFuso(
    fuso?: string | null,
    instante = new Date(),
): Agora {
    const opcoes: Intl.DateTimeFormatOptions = {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hourCycle: 'h23',
    };

    let partes: Intl.DateTimeFormatPart[];

    try {
        partes = new Intl.DateTimeFormat('en-CA', {
            ...opcoes,
            timeZone: fuso ?? undefined,
        }).formatToParts(instante);
    } catch {
        partes = new Intl.DateTimeFormat('en-CA', opcoes).formatToParts(
            instante,
        );
    }

    const parte = (tipo: Intl.DateTimeFormatPartTypes): string =>
        partes.find((encontrada) => encontrada.type === tipo)?.value ?? '00';

    return {
        ano: parte('year'),
        mes: parte('month'),
        dia: parte('day'),
        hora: parte('hour'),
        minuto: parte('minute'),
        segundo: parte('second'),
    };
}

/** Quantos dígitos há antes da posição (para devolver o cursor ao lugar depois da máscara). */
export function digitosAntes(texto: string, posicao: number): number {
    return texto.slice(0, posicao).replace(/\D/g, '').length;
}

/** A posição no texto mascarado logo depois do n-ésimo dígito. */
export function posicaoDepoisDosDigitos(
    texto: string,
    digitos: number,
): number {
    if (digitos <= 0) {
        return 0;
    }

    let contados = 0;

    for (let indice = 0; indice < texto.length; indice++) {
        if (/\d/.test(texto[indice])) {
            contados++;

            if (contados === digitos) {
                return indice + 1;
            }
        }
    }

    return texto.length;
}

/** O máximo de dígitos de um telefone: o DDD e 9 dígitos. */
export const DIGITOS_DO_TELEFONE = 11;

/**
 * Os dígitos do telefone: tira tudo que não é dígito, o 55 do país (quando vem com o "+" ou além
 * dos 11 dígitos) e um 0 na frente (o da operadora: os dois dígitos seguintes são o DDD), e corta no
 * tamanho da máscara. Com `completar` (ao colar e ao sair do campo), o número de 8 dígitos que
 * começa com 9 ganha outro 9 na frente.
 */
export function digitosDoTelefone(texto: string, completar = false): string {
    let digitos = texto.replace(/\D/g, '');

    if (
        (digitos.length > DIGITOS_DO_TELEFONE || /^\s*\+/.test(texto)) &&
        digitos.startsWith('55')
    ) {
        digitos = digitos.slice(2);
    }

    if (digitos.startsWith('0')) {
        digitos = digitos.slice(1);
    }

    digitos = digitos.slice(0, DIGITOS_DO_TELEFONE);

    if (completar && digitos.length === 10 && digitos[2] === '9') {
        digitos = `${digitos.slice(0, 2)}9${digitos.slice(2)}`;
    }

    return digitos;
}

/** O máximo de dígitos de um número internacional (E.164). */
const DIGITOS_DO_INTERNACIONAL = 15;

/**
 * O número internacional: começa com "+" e o DDI não é o 55 (como em `Telefone::normalizar`, no
 * servidor). Fica "+" e os dígitos, até 15; o brasileiro (sem "+" ou com +55) devolve null e segue
 * a máscara.
 */
export function telefoneInternacional(texto: string): string | null {
    if (!texto.trimStart().startsWith('+')) {
        return null;
    }

    const digitos = texto.replace(/\D/g, '');

    if (digitos.startsWith('55')) {
        return null;
    }

    return `+${digitos.slice(0, DIGITOS_DO_INTERNACIONAL)}`;
}
