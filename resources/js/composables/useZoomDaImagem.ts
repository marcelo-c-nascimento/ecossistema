import { computed, ref } from 'vue';

/**
 * Zoom e "mão" da imagem do visualizador (peça igual no Encorpus e no Conectus). A imagem fica
 * ajustada à área (100%); o zoom vai até 8x, por botão, roda do mouse (centrado no ponteiro),
 * teclado (+, - e 0) e duplo clique (ajustado <-> 2x). Com zoom, arrastar (mouse ou dedo) move
 * a imagem, sem deixá-la sair da área. Sem DOM aqui: quem usa informa as medidas (medir) e
 * repassa os eventos; o ImagemComZoom.vue faz isso.
 */
export type MedidasDoZoom = {
    /** A área visível (getBoundingClientRect). */
    area: { left: number; top: number; width: number; height: number };
    /** A imagem ajustada, sem zoom (offsetWidth/offsetHeight não mudam com o transform). */
    imagem: { width: number; height: number };
};

type Ponto = { clientX: number; clientY: number };

export const ZOOM_MINIMO = 1;
export const ZOOM_MAXIMO = 8;

/** Os degraus dos botões e do teclado (porcentagens redondas). */
const DEGRAUS = [1, 1.25, 1.5, 2, 3, 4, 6, 8];

const limitar = (valor: number, minimo: number, maximo: number): number =>
    Math.min(Math.max(valor, minimo), maximo);

export function useZoomDaImagem(medir: () => MedidasDoZoom) {
    const escala = ref(ZOOM_MINIMO);
    const x = ref(0);
    const y = ref(0);
    const arrastando = ref(false);

    let ponteiro: number | null = null;
    let inicio = { clientX: 0, clientY: 0, x: 0, y: 0 };

    const comZoom = computed(() => escala.value > ZOOM_MINIMO);
    const porcentagem = computed(() => Math.round(escala.value * 100));
    const podeAumentar = computed(() => escala.value < ZOOM_MAXIMO);
    const podeDiminuir = computed(() => comZoom.value);
    const estilo = computed(() => ({
        transform: `translate(${x.value}px, ${y.value}px) scale(${escala.value})`,
    }));

    /** Até onde a imagem pode ir para cada lado sem deixar sobra na área. */
    function prender(): void {
        const { area, imagem } = medir();
        const folgaX = Math.max(
            0,
            (imagem.width * escala.value - area.width) / 2,
        );
        const folgaY = Math.max(
            0,
            (imagem.height * escala.value - area.height) / 2,
        );

        x.value = limitar(x.value, -folgaX, folgaX);
        y.value = limitar(y.value, -folgaY, folgaY);
    }

    /** Leva ao zoom pedido mantendo parado o ponto da imagem sob o ponteiro (ou o centro). */
    function zoomPara(nova: number, ponto?: Ponto): void {
        const anterior = escala.value;
        const alvo = limitar(nova, ZOOM_MINIMO, ZOOM_MAXIMO);

        if (alvo === anterior) {
            return;
        }

        const { area } = medir();
        const px = ponto ? ponto.clientX - area.left - area.width / 2 : 0;
        const py = ponto ? ponto.clientY - area.top - area.height / 2 : 0;

        x.value = px - ((px - x.value) * alvo) / anterior;
        y.value = py - ((py - y.value) * alvo) / anterior;
        escala.value = alvo;
        prender();
    }

    function aumentar(): void {
        zoomPara(DEGRAUS.find((d) => d > escala.value + 0.001) ?? ZOOM_MAXIMO);
    }

    function diminuir(): void {
        zoomPara(
            [...DEGRAUS].reverse().find((d) => d < escala.value - 0.001) ??
                ZOOM_MINIMO,
        );
    }

    /** Volta ao tamanho ajustado à área. */
    function ajustar(): void {
        escala.value = ZOOM_MINIMO;
        x.value = 0;
        y.value = 0;
        arrastando.value = false;
        ponteiro = null;
    }

    /** Roda do mouse (com ou sem Ctrl): zoom centrado no ponteiro. */
    function aoRolar(
        evento: Ponto & { deltaY: number; deltaMode?: number },
    ): void {
        const pixels =
            evento.deltaY *
            (evento.deltaMode === 1 ? 16 : evento.deltaMode === 2 ? 400 : 1);

        if (pixels === 0) {
            return;
        }

        zoomPara(
            escala.value * limitar(Math.exp(-pixels * 0.002), 0.5, 2),
            evento,
        );
    }

    /** Duplo clique: do ajustado para 2x no ponto clicado; com zoom, volta ao ajustado. */
    function aoDuploClique(evento: Ponto): void {
        if (comZoom.value) {
            ajustar();
        } else {
            zoomPara(2, evento);
        }
    }

    /** Começa a arrastar (só com zoom). Devolve se pegou o ponteiro. */
    function aoApertar(
        evento: Ponto & { pointerId: number; button?: number },
    ): boolean {
        if (!comZoom.value || ponteiro !== null || (evento.button ?? 0) !== 0) {
            return false;
        }

        ponteiro = evento.pointerId;
        inicio = {
            clientX: evento.clientX,
            clientY: evento.clientY,
            x: x.value,
            y: y.value,
        };
        arrastando.value = true;

        return true;
    }

    function aoMover(evento: Ponto & { pointerId: number }): void {
        if (evento.pointerId !== ponteiro) {
            return;
        }

        x.value = inicio.x + evento.clientX - inicio.clientX;
        y.value = inicio.y + evento.clientY - inicio.clientY;
        prender();
    }

    function aoSoltar(evento: { pointerId: number }): void {
        if (evento.pointerId === ponteiro) {
            ponteiro = null;
            arrastando.value = false;
        }
    }

    /** Teclado: +, - e 0 (sem Ctrl/Cmd, que ficam com o zoom do navegador). Devolve se usou. */
    function aoTeclar(evento: {
        key: string;
        ctrlKey?: boolean;
        metaKey?: boolean;
        altKey?: boolean;
    }): boolean {
        if (evento.ctrlKey || evento.metaKey || evento.altKey) {
            return false;
        }

        if (evento.key === '+' || evento.key === '=') {
            aumentar();
        } else if (evento.key === '-' || evento.key === '_') {
            diminuir();
        } else if (evento.key === '0') {
            ajustar();
        } else {
            return false;
        }

        return true;
    }

    return {
        escala,
        x,
        y,
        arrastando,
        comZoom,
        porcentagem,
        podeAumentar,
        podeDiminuir,
        estilo,
        aumentar,
        diminuir,
        ajustar,
        prender,
        aoRolar,
        aoDuploClique,
        aoApertar,
        aoMover,
        aoSoltar,
        aoTeclar,
    };
}
