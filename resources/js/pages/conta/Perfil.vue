<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    usuario: { nome: string; email: string; papel: string };
}>();
const form = useForm({ nome: props.usuario.nome, email: props.usuario.email });

function salvar(): void {
    form.put('/conta/perfil', {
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
    <Head title="Meu perfil" />
    <CabecalhoDaPagina
        sobretitulo="Minha conta"
        titulo="Perfil"
        :descricao="`Papel: ${usuario.papel}`"
    >
        <template #acoes>
            <Button variant="outline" as-child
                ><Link href="/conta/seguranca"
                    >Senha e verificação</Link
                ></Button
            >
        </template>
    </CabecalhoDaPagina>
    <CardDeSecao>
        <form class="grid max-w-lg gap-4" @submit.prevent="salvar">
            <Campo rotulo="Nome" para="nome" :erro="form.errors.nome"
                ><Input id="nome" v-model="form.nome" required
            /></Campo>
            <Campo rotulo="E-mail" para="email" :erro="form.errors.email"
                ><Input id="email" v-model="form.email" type="email" required
            /></Campo>
            <BarraDeAcoes
                registro="perfil"
                :alterado="form.isDirty"
                :processando="form.processing"
                @descartar="descartar"
            />
        </form>
    </CardDeSecao>
    <!-- O tema é de cada pessoa, neste navegador: vale na hora, sem Salvar. -->
    <CardDeSecao
        titulo="Tema"
        descricao="Claro, escuro ou o mesmo do aparelho. Vale na hora, para você, neste navegador."
        data-teste="tema-da-conta"
    >
        <AppearanceTabs />
    </CardDeSecao>
</template>
