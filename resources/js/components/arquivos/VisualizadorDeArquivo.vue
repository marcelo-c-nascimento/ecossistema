<script setup lang="ts">
import { Download, ExternalLink } from '@lucide/vue';
import { computed } from 'vue';
import ImagemComZoom from '@/components/arquivos/ImagemComZoom.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { ArquivoParaAbrir } from '@/lib/arquivos';
import { enderecoParaBaixar, tipoDoArquivo } from '@/lib/arquivos';

/**
 * O visualizador de arquivo do sistema: imagem centralizada (ajustada à tela, sem distorcer), com
 * zoom e mão para arrastar (ImagemComZoom); PDF ocupando o diálogo, com o zoom do próprio leitor
 * do navegador; áudio e vídeo tocando aqui. "Abrir em nova aba" e "Baixar" ficam como opções
 * secundárias. Fecha com Esc, no X ou clicando fora. Quase sempre usado pelo
 * LinkDeArquivo; também serve direto (v-model:open + arquivo).
 */
const props = defineProps<{
    arquivo: ArquivoParaAbrir | null;
}>();

const aberto = defineModel<boolean>('open', { default: false });

const tipo = computed(() =>
    props.arquivo ? tipoDoArquivo(props.arquivo) : 'outro',
);
const baixar = computed(() =>
    props.arquivo ? enderecoParaBaixar(props.arquivo) : '',
);
</script>

<template>
    <Dialog v-model:open="aberto">
        <DialogContent
            v-if="arquivo"
            class="flex h-[calc(100dvh-2rem)] w-[96vw] max-w-6xl flex-col gap-3 [--dialogo-p:1rem] sm:max-w-6xl"
            data-test="visualizador-de-arquivo"
        >
            <DialogHeader class="min-w-0 pr-8">
                <DialogTitle class="truncate text-base" :title="arquivo.nome">{{
                    arquivo.nome
                }}</DialogTitle>
                <DialogDescription class="sr-only">
                    Visualização do arquivo. Esc fecha.
                </DialogDescription>
            </DialogHeader>

            <div
                class="flex min-h-0 flex-1 items-center justify-center overflow-hidden rounded-md bg-muted/40"
            >
                <ImagemComZoom
                    v-if="tipo === 'imagem'"
                    :key="arquivo.url"
                    :src="arquivo.url"
                    :alt="arquivo.nome"
                    data-test="visualizador-imagem"
                />
                <iframe
                    v-else-if="tipo === 'pdf'"
                    :src="arquivo.url"
                    :title="arquivo.nome"
                    class="size-full rounded-md border-0 bg-background"
                    data-test="visualizador-pdf"
                />
                <video
                    v-else-if="tipo === 'video'"
                    :src="arquivo.url"
                    controls
                    class="max-h-full max-w-full"
                />
                <audio
                    v-else-if="tipo === 'audio'"
                    :src="arquivo.url"
                    controls
                    class="w-full max-w-md"
                />
                <p v-else class="text-sm text-muted-foreground">
                    Este tipo de arquivo abre numa nova aba.
                </p>
            </div>

            <DialogFooter class="gap-2 sm:justify-end">
                <Button variant="outline" size="sm" as-child>
                    <a :href="arquivo.url" target="_blank" rel="noopener"
                        ><ExternalLink />Abrir em nova aba</a
                    >
                </Button>
                <Button variant="outline" size="sm" as-child>
                    <a
                        :href="baixar"
                        :download="arquivo.nome"
                        data-test="visualizador-baixar"
                        ><Download />Baixar</a
                    >
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
