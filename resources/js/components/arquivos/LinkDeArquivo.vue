<script setup lang="ts">
import { ref } from 'vue';
import VisualizadorDeArquivo from '@/components/arquivos/VisualizadorDeArquivo.vue';
import type { ArquivoParaAbrir } from '@/lib/arquivos';
import { abreNoVisualizador } from '@/lib/arquivos';

/**
 * Link de arquivo, igual em todo o sistema: clicar abre imagem, PDF, áudio e vídeo no
 * visualizador; os outros tipos abrem numa nova aba. Ctrl/Cmd/botão do meio seguem o navegador
 * (nova aba). Nunca obriga a salvar para ver: baixar fica no visualizador.
 */
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    arquivo: ArquivoParaAbrir;
}>();

const aberto = ref(false);

function clicar(evento: MouseEvent): void {
    if (
        evento.button !== 0 ||
        evento.ctrlKey ||
        evento.metaKey ||
        evento.shiftKey ||
        evento.altKey ||
        !abreNoVisualizador(props.arquivo)
    ) {
        return;
    }

    evento.preventDefault();
    aberto.value = true;
}
</script>

<template>
    <a
        v-bind="$attrs"
        :href="arquivo.url"
        target="_blank"
        rel="noopener"
        @click="clicar"
        ><slot>{{ arquivo.nome }}</slot></a
    >
    <VisualizadorDeArquivo v-model:open="aberto" :arquivo="arquivo" />
</template>
