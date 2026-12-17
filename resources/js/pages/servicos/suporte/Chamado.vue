<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Send } from '@lucide/vue';
import { ref } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import CampoDeTextoComImagens from '@/components/suporte/CampoDeTextoComImagens.vue';
import ConversaDoChamado from '@/components/suporte/ConversaDoChamado.vue';
import type { TrocaDoChamado } from '@/components/suporte/ConversaDoChamado.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { classeDoSelect, dataEHora } from '@/lib/estilos';

const props = defineProps<{
    chamado: {
        id: number;
        assunto: string;
        empresa: string;
        empresa_id: number;
        sistema: string | null;
        aberto_por: string;
        contato_email: string | null;
        contato_celular: string | null;
        urgencia_rotulo: string;
        status: string;
        status_rotulo: string;
        aberto_em: string;
        prazo_estourado: boolean;
        prazo: string | null;
        conversa: TrocaDoChamado[];
    };
    statuses: { valor: string; rotulo: string }[];
    limites: { arquivos: number; megas: number };
}>();

const form = useForm<{
    mensagem: string;
    status: string;
    imagens: File[];
    arquivos: File[];
}>({
    mensagem: '',
    status: props.chamado.status,
    imagens: [],
    arquivos: [],
});

/** O erro do texto ou de uma das imagens coladas nele. */
function erroDoTexto(): string | undefined {
    const erros: Record<string, string | undefined> = form.errors;

    return (
        erros.mensagem ??
        Object.entries(erros).find(([campo]) =>
            campo.startsWith('imagens'),
        )?.[1]
    );
}
const campoDosArquivos = ref<HTMLInputElement | null>(null);

function enviar(): void {
    form.post(`/servicos/suporte/${props.chamado.id}/mensagens`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset('mensagem', 'imagens', 'arquivos');
            form.status = props.chamado.status;

            if (campoDosArquivos.value) {
                campoDosArquivos.value.value = '';
            }
        },
    });
}
</script>

<template>
    <Head :title="`Chamado #${chamado.id}`" />
    <CabecalhoDaPagina
        sobretitulo="Serviços › Suporte"
        :titulo="`Chamado #${chamado.id}: ${chamado.assunto}`"
        :descricao="`${chamado.empresa}${chamado.sistema ? ` (${chamado.sistema})` : ''} · aberto por ${chamado.aberto_por} em ${dataEHora(chamado.aberto_em)} · Urgência ${chamado.urgencia_rotulo} · ${chamado.status_rotulo}`"
    >
        <template #acoes>
            <Button variant="outline" as-child>
                <Link href="/servicos/suporte"><ArrowLeft /> Chamados</Link>
            </Button>
        </template>
    </CabecalhoDaPagina>

    <p
        v-if="chamado.prazo"
        class="text-sm"
        :class="
            chamado.prazo_estourado
                ? 'text-destructive'
                : 'text-muted-foreground'
        "
        data-test="prazo-do-chamado"
    >
        Primeira resposta até {{ dataEHora(chamado.prazo)
        }}<span v-if="chamado.prazo_estourado"> (prazo estourado)</span>.
    </p>

    <CardDeSecao titulo="Conversa">
        <ConversaDoChamado :conversa="chamado.conversa" lado="markcel" />
    </CardDeSecao>

    <CardDeSecao
        titulo="Responder"
        :descricao="`Quem abriu é avisado no sino do sistema, por e-mail (${chamado.contato_email ?? 'sem e-mail'}), com o texto, as imagens e os arquivos, e por WhatsApp (${chamado.contato_celular ?? 'sem celular'}), só com o número, o assunto e o link.`"
    >
        <form
            class="grid gap-4 md:grid-cols-[1fr_16rem]"
            data-test="form-resposta-markcel"
            @submit.prevent="enviar"
        >
            <Campo
                rotulo="Mensagem"
                para="mensagem"
                :erro="erroDoTexto()"
                class="md:row-span-2"
            >
                <CampoDeTextoComImagens
                    id="mensagem"
                    v-model="form.mensagem"
                    v-model:imagens="form.imagens"
                    :linhas="5"
                    :maximo-de-imagens="limites.arquivos"
                    :megas="limites.megas"
                    :invalido="!!erroDoTexto()"
                    data-test="markcel-mensagem"
                />
            </Campo>
            <Campo rotulo="Status" para="status" :erro="form.errors.status">
                <select
                    id="status"
                    v-model="form.status"
                    :class="classeDoSelect"
                    data-test="markcel-status"
                >
                    <option
                        v-for="s in statuses"
                        :key="s.valor"
                        :value="s.valor"
                    >
                        {{ s.rotulo }}
                    </option>
                </select>
            </Campo>
            <Campo
                :rotulo="`Arquivos (até ${limites.arquivos}, ${limites.megas} MB cada)`"
                para="arquivos"
                :erro="form.errors.arquivos ?? form.errors['arquivos.0']"
            >
                <input
                    id="arquivos"
                    ref="campoDosArquivos"
                    type="file"
                    multiple
                    class="text-sm"
                    @change="
                        form.arquivos = Array.from(
                            ($event.target as HTMLInputElement).files ?? [],
                        )
                    "
                />
            </Campo>
            <div class="flex justify-end md:col-span-2">
                <Button
                    type="submit"
                    :disabled="form.processing"
                    data-test="markcel-enviar"
                >
                    <Spinner v-if="form.processing" /><Send v-else /> Enviar
                </Button>
            </div>
        </form>
    </CardDeSecao>
</template>
