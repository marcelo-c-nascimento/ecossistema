<script setup lang="ts">
import { Paperclip } from '@lucide/vue';
import LinkDeArquivo from '@/components/arquivos/LinkDeArquivo.vue';
import { dataEHora } from '@/lib/estilos';

export type ArquivoDoChamado = {
    id: number;
    nome: string;
    tamanho: number;
    url: string;
};

/** O texto em partes, na ordem: trechos de texto e as imagens coladas nele (sem HTML). */
export type ParteDoTexto =
    | { tipo: 'texto'; texto: string }
    | { tipo: 'imagem'; id: number; nome: string; url: string };

export type TrocaDoChamado = {
    id: number;
    autor: 'cliente' | 'markcel';
    autor_nome: string;
    texto: string | null;
    partes: ParteDoTexto[];
    status_novo: string | null;
    quando: string;
    arquivos: ArquivoDoChamado[];
};

/**
 * A conversa do chamado de suporte (o cliente e a MarkCel), igual nas duas áreas. "Lado" diz de
 * quem é a tela: as trocas dela ficam à direita.
 */
defineProps<{
    conversa: TrocaDoChamado[];
    lado: 'cliente' | 'markcel';
}>();

function tamanho(bytes: number): string {
    return bytes >= 1024 * 1024
        ? `${(bytes / 1024 / 1024).toFixed(1).replace('.', ',')} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}
</script>

<template>
    <ol class="space-y-3" data-test="conversa-do-chamado">
        <li
            v-for="t in conversa"
            :key="t.id"
            class="flex"
            :class="t.autor === lado ? 'justify-end' : 'justify-start'"
        >
            <div
                class="max-w-[85%] rounded-lg border px-3 py-2 text-sm"
                :class="
                    t.autor === lado
                        ? 'border-primary/30 bg-primary/5'
                        : 'border-border bg-card'
                "
            >
                <p class="mb-1 text-xs text-muted-foreground">
                    <span class="font-medium text-foreground">{{
                        t.autor === 'markcel' ? 'MarkCel' : t.autor_nome
                    }}</span>
                    · {{ dataEHora(t.quando) }}
                </p>
                <p
                    v-if="t.status_novo"
                    class="text-xs font-medium text-primary"
                    data-test="troca-status"
                >
                    Status: {{ t.status_novo }}
                </p>
                <template v-for="(p, i) in t.partes" :key="i">
                    <p
                        v-if="p.tipo === 'texto'"
                        class="break-words whitespace-pre-wrap"
                    >
                        {{ p.texto }}
                    </p>
                    <LinkDeArquivo
                        v-else
                        :arquivo="{ url: p.url, nome: p.nome, mime: 'image/*' }"
                        class="my-1 block w-fit"
                        data-test="imagem-do-texto"
                        ><img
                            :src="p.url"
                            :alt="p.nome"
                            loading="lazy"
                            class="h-auto max-h-64 w-auto max-w-full rounded-md border border-border"
                    /></LinkDeArquivo>
                </template>
                <ul v-if="t.arquivos.length" class="mt-2 space-y-1">
                    <li v-for="a in t.arquivos" :key="a.id">
                        <LinkDeArquivo
                            :arquivo="a"
                            class="inline-flex items-center gap-1 text-xs text-primary underline-offset-2 hover:underline"
                            data-test="arquivo-do-chamado"
                            ><Paperclip class="size-3.5" />{{ a.nome }}
                            <span class="text-muted-foreground"
                                >({{ tamanho(a.tamanho) }})</span
                            ></LinkDeArquivo
                        >
                    </li>
                </ul>
            </div>
        </li>
    </ol>
</template>
