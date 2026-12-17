<script setup lang="ts">
import { Document } from '@tiptap/extension-document';
import { HardBreak } from '@tiptap/extension-hard-break';
import { Image } from '@tiptap/extension-image';
import { Paragraph } from '@tiptap/extension-paragraph';
import { Text } from '@tiptap/extension-text';
import { Placeholder, TrailingNode, UndoRedo } from '@tiptap/extensions';
import { Fragment, Slice } from '@tiptap/pm/model';
import type { Node as NoDoTexto } from '@tiptap/pm/model';
import type { EditorView } from '@tiptap/pm/view';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { onBeforeUnmount, ref, watch } from 'vue';
import { classeDoCampo } from '@/lib/estilos';
import { cn } from '@/lib/utils';

/**
 * O campo de texto do Suporte que aceita imagem colada (Ctrl+V) ou arrastada: a imagem fica no
 * ponto do cursor, como miniatura, e sai com Backspace. Sem barra de formatação: o texto é puro.
 *
 * O v-model é o texto puro com o marcador [[imagem:N]] no lugar de cada imagem (N é a posição
 * em v-model:imagens, os arquivos a enviar). Nunca sai HTML daqui.
 */
const props = withDefaults(
    defineProps<{
        modelValue: string;
        imagens: File[];
        id?: string;
        linhas?: number;
        placeholder?: string;
        maximoDeImagens: number;
        megas: number;
        invalido?: boolean;
        dataTest?: string;
    }>(),
    {
        id: undefined,
        linhas: 4,
        placeholder:
            'Escreva a mensagem. Para incluir uma imagem, cole (Ctrl+V) ou arraste para cá.',
        invalido: false,
        dataTest: undefined,
    },
);

const emit = defineEmits<{
    'update:modelValue': [valor: string];
    'update:imagens': [imagens: File[]];
}>();

const TIPOS = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
const EXTENSOES: Record<string, string> = {
    'image/png': 'png',
    'image/jpeg': 'jpg',
    'image/webp': 'webp',
    'image/gif': 'gif',
};

/** O endereço local (blob:) de cada imagem colada → o arquivo a enviar. */
const arquivoDaImagem = new Map<string, File>();
const aviso = ref('');
let ultimoTexto = props.modelValue;
let coladas = 0;

const editor = useEditor({
    extensions: [
        Document,
        Paragraph,
        Text,
        HardBreak,
        UndoRedo,
        TrailingNode,
        Image.configure({
            inline: false,
            allowBase64: false,
            HTMLAttributes: {
                class: 'my-1 block h-auto max-h-48 w-auto max-w-full rounded-md border border-border',
            },
        }),
        Placeholder.configure({ placeholder: () => props.placeholder }),
    ],
    content: paragrafosDe(props.modelValue),
    editorProps: {
        attributes: {
            ...(props.id ? { id: props.id } : {}),
            ...(props.dataTest ? { 'data-test': props.dataTest } : {}),
            role: 'textbox',
            'aria-multiline': 'true',
            class: 'outline-none whitespace-pre-wrap break-words',
            style: `min-height: ${props.linhas * 1.5}rem`,
        },
        handlePaste: (view, evento) => {
            const imagens = imagensDe(evento.clipboardData);

            if (imagens.length) {
                inserirImagens(imagens);

                return true;
            }

            // Colar texto vem sempre como texto puro (sem formatação nem imagem de outro site).
            inserirTexto(
                view,
                evento.clipboardData?.getData('text/plain') ?? '',
            );

            return true;
        },
        handleDrop: (view, evento, _slice, movido) => {
            if (movido) {
                return false;
            }

            const posicao = view.posAtCoords({
                left: evento.clientX,
                top: evento.clientY,
            })?.pos;
            const imagens = imagensDe(evento.dataTransfer);

            if (imagens.length) {
                inserirImagens(imagens, posicao);

                return true;
            }

            inserirTexto(
                view,
                evento.dataTransfer?.getData('text/plain') ?? '',
                posicao,
            );

            return true;
        },
    },
    onUpdate: () => publicar(),
});

function imagensDe(dados: DataTransfer | null): File[] {
    return Array.from(dados?.files ?? []).filter((f) =>
        f.type.startsWith('image/'),
    );
}

function paragrafosDe(texto: string): string {
    // Para começar (ou recomeçar) com um texto: um parágrafo por linha.
    const escapar = (s: string) =>
        s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    return texto === ''
        ? ''
        : texto
              .split('\n')
              .map((linha) => `<p>${escapar(linha)}</p>`)
              .join('');
}

function imagensNoTexto(): number {
    let total = 0;
    editor.value?.state.doc.descendants((no) => {
        if (no.type.name === 'image') {
            total++;
        }
    });

    return total;
}

function inserirImagens(arquivos: File[], posicao?: number): void {
    const instancia = editor.value;

    if (!instancia) {
        return;
    }

    aviso.value = '';
    const nos: { type: 'image'; attrs: { src: string; alt: string } }[] = [];
    let total = imagensNoTexto();

    for (const arquivo of arquivos) {
        if (!TIPOS.includes(arquivo.type)) {
            aviso.value = 'Só imagens PNG, JPG, WEBP ou GIF.';
            continue;
        }

        if (arquivo.size > props.megas * 1024 * 1024) {
            aviso.value = `Cada imagem pode ter até ${props.megas} MB.`;
            continue;
        }

        if (total >= props.maximoDeImagens) {
            aviso.value = `Até ${props.maximoDeImagens} imagens por mensagem.`;
            break;
        }

        // A imagem colada costuma vir como "image.png": cada uma ganha um nome próprio.
        coladas++;
        const nome =
            arquivo.name && arquivo.name !== 'image.png'
                ? arquivo.name
                : `imagem-${coladas}.${EXTENSOES[arquivo.type]}`;
        const final = new File([arquivo], nome, { type: arquivo.type });
        const endereco = URL.createObjectURL(final);
        arquivoDaImagem.set(endereco, final);
        nos.push({ type: 'image', attrs: { src: endereco, alt: nome } });
        total++;
    }

    if (!nos.length) {
        return;
    }

    if (posicao === undefined) {
        instancia.chain().focus().insertContent(nos).run();
    } else {
        instancia.chain().focus().insertContentAt(posicao, nos).run();
    }
}

function inserirTexto(view: EditorView, texto: string, posicao?: number): void {
    const linhas = texto.replace(/\r\n?/g, '\n').split('\n');

    if (texto === '') {
        return;
    }

    const { schema } = view.state;
    const nos: NoDoTexto[] = [];
    linhas.forEach((linha, i) => {
        if (i > 0) {
            nos.push(schema.nodes.hardBreak.create());
        }

        if (linha !== '') {
            nos.push(schema.text(linha));
        }
    });
    const pedaco = new Slice(Fragment.fromArray(nos), 0, 0);
    const tr =
        posicao === undefined
            ? view.state.tr.replaceSelection(pedaco)
            : view.state.tr.replaceRange(posicao, posicao, pedaco);
    view.dispatch(tr.scrollIntoView());
}

/** O documento → texto puro com [[imagem:N]] e a lista das imagens, na ordem. */
function publicar(): void {
    const instancia = editor.value;

    if (!instancia) {
        return;
    }

    const imagens: File[] = [];
    const blocos: string[] = [];
    instancia.state.doc.forEach((bloco) => {
        if (bloco.type.name === 'image') {
            const arquivo = arquivoDaImagem.get(String(bloco.attrs.src));

            // Imagem que não veio de uma colagem daqui (de outro site) não vai.
            if (arquivo) {
                blocos.push(`[[imagem:${imagens.length}]]`);
                imagens.push(arquivo);
            }

            return;
        }

        let linha = '';
        bloco.forEach((no) => {
            if (no.type.name === 'hardBreak') {
                linha += '\n';
            } else if (no.isText) {
                // Quem digita o marcador à mão não aponta para imagem nenhuma.
                linha += (no.text ?? '').replace(/\[\[imagem:/g, '[[ imagem:');
            }
        });
        blocos.push(linha);
    });

    ultimoTexto = blocos.join('\n').replace(/\s+$/, '');
    emit('update:modelValue', ultimoTexto);
    emit('update:imagens', imagens);
}

// O formulário limpo por fora (depois de enviar): o campo recomeça.
watch(
    () => props.modelValue,
    (valor) => {
        if (valor === ultimoTexto || !editor.value) {
            return;
        }

        ultimoTexto = valor;
        editor.value.commands.setContent(paragrafosDe(valor), {
            emitUpdate: false,
        });
        liberarImagens();
        aviso.value = '';

        if (props.imagens.length) {
            emit('update:imagens', []);
        }
    },
);

function liberarImagens(): void {
    arquivoDaImagem.forEach((_arquivo, endereco) =>
        URL.revokeObjectURL(endereco),
    );
    arquivoDaImagem.clear();
}

onBeforeUnmount(() => {
    editor.value?.destroy();
    liberarImagens();
});
</script>

<template>
    <div>
        <div
            :class="
                cn(
                    classeDoCampo,
                    'cursor-text focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50',
                    'campo-de-texto-com-imagens',
                )
            "
            :aria-invalid="invalido || undefined"
            @click="editor?.commands.focus()"
        >
            <EditorContent :editor="editor" />
        </div>
        <p
            v-if="aviso"
            class="mt-1 text-xs text-destructive"
            data-test="aviso-da-imagem"
        >
            {{ aviso }}
        </p>
    </div>
</template>

<style scoped>
.campo-de-texto-com-imagens :deep(p.is-editor-empty:first-child::before) {
    content: attr(data-placeholder);
    float: left;
    height: 0;
    pointer-events: none;
    color: var(--muted-foreground);
}

.campo-de-texto-com-imagens :deep(img.ProseMirror-selectednode) {
    outline: 2px solid var(--ring);
    outline-offset: 2px;
}
</style>
