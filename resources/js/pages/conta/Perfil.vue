<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    usuario: { nome: string; email: string; papel: string };
}>();
const form = useForm({ nome: props.usuario.nome, email: props.usuario.email });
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
        <form
            class="grid max-w-lg gap-4"
            @submit.prevent="form.put('/conta/perfil')"
        >
            <Campo rotulo="Nome" para="nome" :erro="form.errors.nome"
                ><Input id="nome" v-model="form.nome" required
            /></Campo>
            <Campo rotulo="E-mail" para="email" :erro="form.errors.email"
                ><Input id="email" v-model="form.email" type="email" required
            /></Campo>
            <Button type="submit" class="w-fit" :disabled="form.processing"
                >Salvar</Button
            >
        </form>
    </CardDeSecao>
</template>
