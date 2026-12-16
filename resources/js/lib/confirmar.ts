import { reactive } from 'vue';

/**
 * Confirmações e avisos na própria tela, no lugar de confirm/alert/prompt do navegador (que
 * podem ser bloqueados dentro do iframe do sistema ligado). O diálogo fica no layout
 * (DialogoDaTela); as telas só chamam confirmar() ou mostrarParaCopiar().
 */
export type PedidoDeConfirmacao = {
    titulo: string;
    descricao?: string;
    /** Texto do botão de confirmar. */
    confirmar?: string;
    /** Ação que apaga ou cancela algo: botão vermelho. */
    perigo?: boolean;
};

type Estado = {
    aberto: boolean;
    pedido: PedidoDeConfirmacao & { copiar?: string };
    responder: (sim: boolean) => void;
};

export const dialogoDaTela = reactive<Estado>({
    aberto: false,
    pedido: { titulo: '' },
    responder: () => {},
});

function abrir(pedido: Estado['pedido']): Promise<boolean> {
    // Um pedido novo responde "não" ao que estava aberto.
    dialogoDaTela.responder(false);

    return new Promise((resolver) => {
        dialogoDaTela.pedido = pedido;
        dialogoDaTela.responder = (sim: boolean) => {
            dialogoDaTela.responder = () => {};
            dialogoDaTela.aberto = false;
            resolver(sim);
        };
        dialogoDaTela.aberto = true;
    });
}

/** Pergunta na tela; resolve true se a pessoa confirmou. */
export function confirmar(pedido: PedidoDeConfirmacao): Promise<boolean> {
    return abrir(pedido);
}

/** Mostra um texto selecionado para copiar (quando a área de transferência não está liberada). */
export async function mostrarParaCopiar(
    texto: string,
    titulo = 'Copie o texto',
): Promise<void> {
    await abrir({ titulo, copiar: texto, confirmar: 'Fechar' });
}
