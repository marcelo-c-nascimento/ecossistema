/**
 * Linha de grade inteira clicável (ex.: a lista de chamados): o clique em qualquer ponto da
 * linha faz a mesma coisa que o link principal dela. O link continua na linha, para o teclado e o
 * leitor de tela; a linha leva `data-clicavel` (a mãozinha vem da regra do app.css).
 *
 * Uso: `<tr data-clicavel @click="cliqueNaLinha($event, () => abrir(c.id))">`.
 *
 * Não age quando o clique foi num link, botão ou campo dentro da linha (esses já fazem a própria
 * ação; sem isso o clique no link abriria duas vezes) nem quando o usuário só selecionou texto.
 * O `@click.stop` no `<Link>` do Inertia não resolve: o Link troca o onClick recebido pelo dele.
 */
const ELEMENTOS_INTERATIVOS = [
    'a[href]',
    'button',
    'input',
    'select',
    'textarea',
    'label',
    'summary',
    '[role="button"]',
    '[role="link"]',
    '[role="checkbox"]',
    '[role="menuitem"]',
    '[contenteditable="true"]',
].join(', ');

export function cliqueNaLinha(evento: MouseEvent, acao: () => void): void {
    const linha = evento.currentTarget as Element | null;
    const alvo = evento.target as Element | null;
    const interativo = alvo?.closest?.(ELEMENTOS_INTERATIVOS) ?? null;

    if (interativo && interativo !== linha && linha?.contains(interativo)) {
        return;
    }

    if ((globalThis.getSelection?.()?.toString() ?? '') !== '') {
        return;
    }

    acao();
}
