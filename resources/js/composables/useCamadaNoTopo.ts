import { injectDialogRootContext } from 'reka-ui';
import { ref, watch } from 'vue';

/**
 * A gaveta ou o diálogo que abre por último fica por cima dos que já estavam abertos (ex.: a
 * ficha aberta pelo nome da pessoa na gaveta do agendamento). O portal vai para o fim do
 * `body` quando é montado, e não quando abre: por isso ele é remontado a cada abertura
 * (`:key` com a chave devolvida), sem mudar o z-index (as listas e dicas de dentro continuam
 * por cima). Fechar não muda a chave, para a animação de saída terminar.
 */
export function useCamadaNoTopo() {
    const { open } = injectDialogRootContext();
    const chave = ref(0);

    watch(open, (aberto) => {
        if (aberto) {
            chave.value++;
        }
    });

    return chave;
}
