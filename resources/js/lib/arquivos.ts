/**
 * Abrir arquivo na tela: imagem e PDF (e áudio e vídeo) abrem no visualizador do sistema; o
 * resto abre numa nova aba do navegador. Baixar é a opção secundária (?baixar=1 no mesmo link:
 * o servidor responde como anexo; nos links assinados, o parâmetro fica fora da assinatura).
 */
export type TipoDoArquivo = 'imagem' | 'pdf' | 'video' | 'audio' | 'outro';

export type ArquivoParaAbrir = {
    url: string;
    nome: string;
    mime?: string | null;
    /** O link de baixar, quando o servidor já manda um; senão, o mesmo link com ?baixar=1. */
    baixar?: string | null;
};

const PorExtensao: Record<string, TipoDoArquivo> = {
    jpg: 'imagem',
    jpeg: 'imagem',
    png: 'imagem',
    gif: 'imagem',
    webp: 'imagem',
    bmp: 'imagem',
    avif: 'imagem',
    pdf: 'pdf',
    mp4: 'video',
    webm: 'video',
    mov: 'video',
    mp3: 'audio',
    ogg: 'audio',
    oga: 'audio',
    opus: 'audio',
    m4a: 'audio',
    wav: 'audio',
    aac: 'audio',
};

export function tipoDoArquivo(arquivo: {
    nome?: string | null;
    mime?: string | null;
}): TipoDoArquivo {
    const mime = (arquivo.mime ?? '').split(';')[0].trim().toLowerCase();

    if (mime !== '') {
        if (mime === 'application/pdf') {
            return 'pdf';
        }

        // SVG pode ter script: o servidor manda como anexo; aqui abre em nova aba (baixa).
        if (mime.startsWith('image/') && mime !== 'image/svg+xml') {
            return mime === 'image/heic' || mime === 'image/heif'
                ? 'outro'
                : 'imagem';
        }

        if (mime.startsWith('video/')) {
            return 'video';
        }

        if (mime.startsWith('audio/')) {
            return 'audio';
        }

        return 'outro';
    }

    const extensao = (arquivo.nome ?? '').split('.').pop()?.toLowerCase() ?? '';

    return (arquivo.nome ?? '').includes('.')
        ? (PorExtensao[extensao] ?? 'outro')
        : 'outro';
}

/** Abre no visualizador do sistema (os outros tipos vão para uma nova aba). */
export function abreNoVisualizador(arquivo: {
    nome?: string | null;
    mime?: string | null;
}): boolean {
    return tipoDoArquivo(arquivo) !== 'outro';
}

/** O mesmo link com ?baixar=1 (relativo continua relativo). */
export function enderecoParaBaixar(arquivo: ArquivoParaAbrir): string {
    if (arquivo.baixar) {
        return arquivo.baixar;
    }

    const [semAncora, ancora] = arquivo.url.split('#', 2);
    const jaPede = /[?&]baixar=/.test(semAncora);
    const separador = semAncora.includes('?') ? '&' : '?';

    return `${jaPede ? semAncora : `${semAncora}${separador}baixar=1`}${ancora !== undefined ? `#${ancora}` : ''}`;
}
