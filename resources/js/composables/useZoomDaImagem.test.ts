import { describe, expect, it } from 'vitest';
import {
    useZoomDaImagem,
    ZOOM_MAXIMO,
    ZOOM_MINIMO,
} from '@/composables/useZoomDaImagem';

/** Área de 800x600 na tela (a partir de 100,50) com a imagem ajustada em 800x400. */
const medidas = () => ({
    area: { left: 100, top: 50, width: 800, height: 600 },
    imagem: { width: 800, height: 400 },
});

/** O centro da área, em coordenadas da tela. */
const centro = { clientX: 500, clientY: 350 };

describe('useZoomDaImagem', () => {
    it('zooms in and out by button steps and shows the percentage', () => {
        const zoom = useZoomDaImagem(medidas);

        expect(zoom.porcentagem.value).toBe(100);
        expect(zoom.podeDiminuir.value).toBe(false);

        zoom.aumentar();
        expect(zoom.porcentagem.value).toBe(125);
        zoom.aumentar();
        zoom.aumentar();
        expect(zoom.porcentagem.value).toBe(200);
        expect(zoom.estilo.value.transform).toBe(
            'translate(0px, 0px) scale(2)',
        );

        zoom.diminuir();
        expect(zoom.porcentagem.value).toBe(150);
    });

    it('keeps the zoom between the fitted size and 8x', () => {
        const zoom = useZoomDaImagem(medidas);

        zoom.diminuir();
        expect(zoom.escala.value).toBe(ZOOM_MINIMO);

        for (let i = 0; i < 20; i++) {
            zoom.aumentar();
        }

        expect(zoom.escala.value).toBe(ZOOM_MAXIMO);
        expect(zoom.podeAumentar.value).toBe(false);

        for (let i = 0; i < 50; i++) {
            zoom.aoRolar({ ...centro, deltaY: -500 });
        }

        expect(zoom.escala.value).toBe(ZOOM_MAXIMO);
    });

    it('zooms with the mouse wheel around the pointer', () => {
        const zoom = useZoomDaImagem(medidas);
        // 200px à direita do centro da área.
        const ponto = { clientX: 700, clientY: 350, deltaY: -100 };

        zoom.aoRolar(ponto);

        expect(zoom.escala.value).toBeGreaterThan(1);
        // O ponto da imagem sob o ponteiro continua sob o ponteiro.
        const local = (200 - zoom.x.value) / zoom.escala.value;
        expect(local).toBeCloseTo(200);

        zoom.aoRolar({ ...ponto, deltaY: 1000 });
        expect(zoom.escala.value).toBe(1);
        expect(zoom.x.value).toBe(0);
        expect(zoom.y.value).toBe(0);
    });

    it('drags the image only when zoomed, without leaving the area', () => {
        const zoom = useZoomDaImagem(medidas);

        expect(zoom.aoApertar({ ...centro, pointerId: 1 })).toBe(false);
        zoom.aoMover({ clientX: 900, clientY: 350, pointerId: 1 });
        expect(zoom.x.value).toBe(0);

        zoom.aumentar();
        zoom.aumentar();
        zoom.aumentar(); // 2x: imagem de 1600x800 numa área de 800x600

        expect(zoom.aoApertar({ ...centro, pointerId: 1 })).toBe(true);
        expect(zoom.arrastando.value).toBe(true);
        zoom.aoMover({ clientX: 600, clientY: 380, pointerId: 1 });
        expect(zoom.x.value).toBe(100);
        expect(zoom.y.value).toBe(30);

        // Puxar demais: para na borda (sobra de 400px na largura, 100px na altura).
        zoom.aoMover({ clientX: 5000, clientY: -5000, pointerId: 1 });
        expect(zoom.x.value).toBe(400);
        expect(zoom.y.value).toBe(-100);

        // Outro dedo não mexe; soltar encerra.
        zoom.aoMover({ clientX: 0, clientY: 0, pointerId: 2 });
        expect(zoom.x.value).toBe(400);
        zoom.aoSoltar({ pointerId: 1 });
        expect(zoom.arrastando.value).toBe(false);
        zoom.aoMover({ clientX: 0, clientY: 0, pointerId: 1 });
        expect(zoom.x.value).toBe(400);
    });

    it('goes back to the fitted size by button, key 0 and double click', () => {
        const zoom = useZoomDaImagem(medidas);

        zoom.aoDuploClique({ clientX: 700, clientY: 350 });
        expect(zoom.escala.value).toBe(2);
        expect(zoom.x.value).toBe(-200);

        zoom.aoDuploClique(centro);
        expect(zoom.escala.value).toBe(1);
        expect(zoom.x.value).toBe(0);

        expect(zoom.aoTeclar({ key: '+' })).toBe(true);
        expect(zoom.aoTeclar({ key: '+' })).toBe(true);
        expect(zoom.porcentagem.value).toBe(150);
        expect(zoom.aoTeclar({ key: '-' })).toBe(true);
        expect(zoom.porcentagem.value).toBe(125);
        expect(zoom.aoTeclar({ key: '0' })).toBe(true);
        expect(zoom.porcentagem.value).toBe(100);

        // Ctrl/Cmd com + e - continuam com o zoom do navegador.
        expect(zoom.aoTeclar({ key: '+', ctrlKey: true })).toBe(false);
        expect(zoom.aoTeclar({ key: 'a' })).toBe(false);

        zoom.aumentar();
        zoom.ajustar();
        expect(zoom.estilo.value.transform).toBe(
            'translate(0px, 0px) scale(1)',
        );
    });
});
