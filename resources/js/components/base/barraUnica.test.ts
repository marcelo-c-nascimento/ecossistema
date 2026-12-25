import { renderToString } from '@vue/server-renderer';
import { describe, expect, it } from 'vitest';
import { createSSRApp, defineComponent, h, ref } from 'vue';
import type { ParteDaBarra } from '@/components/base/barraUnica';
import {
    criarBarraUnica,
    usarParteDaBarra,
} from '@/components/base/barraUnica';

type Parte = ParteDaBarra & {
    sujo: { value: boolean };
    gravadas: string[];
};

/** Uma parte de mentira: grava (ou falha) e anota a ordem. */
function parte(nome: string, ordem: string[], falha = false): Parte {
    const sujo = ref(false);

    return {
        sujo,
        gravadas: ordem,
        alterado: () => sujo.value,
        processando: () => false,
        salvar: async () => {
            ordem.push(nome);

            if (!falha) {
                sujo.value = false;
            }

            return !falha;
        },
        descartar: () => (sujo.value = false),
    };
}

/** Monta a tela com as partes dentro e devolve a barra única dela. */
async function montar(partes: ParteDaBarra[]) {
    let barra: ReturnType<typeof criarBarraUnica> | undefined;
    const entrou: boolean[] = [];
    const Filho = defineComponent({
        props: { indice: { type: Number, required: true } },
        setup(props) {
            entrou.push(usarParteDaBarra(partes[props.indice]));

            return () => h('div');
        },
    });
    const Tela = defineComponent({
        setup() {
            barra = criarBarraUnica();

            return () =>
                h(
                    'div',
                    partes.map((_, i) => h(Filho, { indice: i })),
                );
        },
    });

    await renderToString(createSSRApp(Tela));

    return { barra: barra!, entrou };
}

describe('barraUnica', () => {
    it('saves only the changed parts, one after the other, and discards all', async () => {
        const ordem: string[] = [];
        const a = parte('a', ordem);
        const b = parte('b', ordem);
        const c = parte('c', ordem);
        const { barra, entrou } = await montar([a, b, c]);

        expect(entrou).toEqual([true, true, true]);
        expect(barra.temPartes.value).toBe(true);
        expect(barra.alterado.value).toBe(false);

        a.sujo.value = true;
        c.sujo.value = true;
        expect(barra.alterado.value).toBe(true);

        await barra.salvar();
        expect(ordem).toEqual(['a', 'c']);
        expect(barra.alterado.value).toBe(false);

        b.sujo.value = true;
        barra.descartar();
        expect(barra.alterado.value).toBe(false);
    });

    it('stops at the first part that comes back with an error', async () => {
        const ordem: string[] = [];
        const a = parte('a', ordem, true);
        const b = parte('b', ordem);
        const { barra } = await montar([a, b]);

        a.sujo.value = true;
        b.sujo.value = true;
        await barra.salvar();

        expect(ordem).toEqual(['a']);
        expect(barra.alterado.value).toBe(true);
    });

    it('does not count the parts that are not active', async () => {
        const ordem: string[] = [];
        const a = { ...parte('a', ordem), ativa: () => false };
        const { barra } = await montar([a]);

        a.sujo.value = true;
        expect(barra.temPartes.value).toBe(false);
        expect(barra.alterado.value).toBe(false);
    });

    it('without the screen bar, the form keeps its own bar', () => {
        const app = createSSRApp(
            defineComponent({
                setup() {
                    const entrou = usarParteDaBarra(parte('a', []));

                    return () => h('p', String(entrou));
                },
            }),
        );

        return renderToString(app).then((html) =>
            expect(html).toContain('false'),
        );
    });
});
