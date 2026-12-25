<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed } from 'vue';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CampoFormatado from '@/components/base/CampoFormatado.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    configuracao: {
        email: string | null;
        celular: string | null;
        prazo_normal_horas: number;
        prazo_urgente_horas: number;
    };
}>();

const pagina = usePage();
const administrador = computed(
    () => !!pagina.props.auth.usuario?.administrador,
);

const form = useForm({
    email: props.configuracao.email ?? '',
    celular: props.configuracao.celular ?? '',
    prazo_normal_horas: props.configuracao.prazo_normal_horas,
    prazo_urgente_horas: props.configuracao.prazo_urgente_horas,
});

function salvar(): void {
    form.put('/servicos/suporte/configuracoes', {
        preserveScroll: true,
        onSuccess: () => form.defaults(),
    });
}

function descartar(): void {
    form.reset();
    form.clearErrors();
}
</script>

<template>
    <Head title="Configurações do Suporte" />
    <CabecalhoDaPagina
        sobretitulo="Serviços › Suporte"
        titulo="Configurações do Suporte"
        descricao="Para onde vão os avisos de chamado novo e de mensagem nova dos clientes, e o prazo da primeira resposta."
    >
        <template #acoes>
            <Button variant="outline" as-child>
                <Link href="/servicos/suporte"><ArrowLeft /> Chamados</Link>
            </Button>
        </template>
    </CabecalhoDaPagina>

    <CardDeSecao>
        <form class="grid gap-4 md:grid-cols-2" @submit.prevent="salvar">
            <fieldset :disabled="!administrador" class="contents">
                <Campo
                    rotulo="E-mail do suporte"
                    para="email"
                    :erro="form.errors.email"
                    ajuda="Também aparece na tela Suporte dos clientes, para quando ela estiver fora do ar."
                >
                    <Input
                        id="email"
                        v-model="form.email"
                        type="email"
                        data-test="suporte-email"
                    />
                </Campo>
                <Campo
                    rotulo="Celular do suporte"
                    para="celular"
                    :erro="form.errors.celular"
                    ajuda="O aviso pelo WhatsApp sai pelo número da própria empresa cliente."
                >
                    <CampoFormatado
                        id="celular"
                        v-model="form.celular"
                        tipo="telefone"
                        data-test="suporte-celular"
                    />
                </Campo>
                <Campo
                    rotulo="Prazo da primeira resposta: Normal (horas)"
                    para="prazo_normal_horas"
                    :erro="form.errors.prazo_normal_horas"
                >
                    <Input
                        id="prazo_normal_horas"
                        v-model.number="form.prazo_normal_horas"
                        type="number"
                        min="1"
                        max="720"
                        required
                    />
                </Campo>
                <Campo
                    rotulo="Prazo da primeira resposta: Urgente (horas)"
                    para="prazo_urgente_horas"
                    :erro="form.errors.prazo_urgente_horas"
                >
                    <Input
                        id="prazo_urgente_horas"
                        v-model.number="form.prazo_urgente_horas"
                        type="number"
                        min="1"
                        max="720"
                        required
                    />
                </Campo>
            </fieldset>
            <div v-if="administrador" class="md:col-span-2">
                <BarraDeAcoes
                    registro="configurações do Suporte"
                    :alterado="form.isDirty"
                    :processando="form.processing"
                    @descartar="descartar"
                />
            </div>
        </form>
    </CardDeSecao>
</template>
