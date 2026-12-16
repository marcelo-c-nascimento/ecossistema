<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import ConfiguracaoDosItens from '@/components/ecossistema/ConfiguracaoDosItens.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirmar } from '@/lib/confirmar';
import type { ConfiguracaoDoSistema } from '@/types/ecossistema';

const props = defineProps<{
    tipo: { id: number; nome: string };
    area: { id: number; nome: string; descricao: string | null };
    configuracao: ConfiguracaoDoSistema[];
    empresas: { id: number; nome: string; codigo: string }[];
}>();

const pagina = usePage();
const administrador = computed(
    () => !!pagina.props.auth.usuario?.administrador,
);
const base = computed(
    () => `/tipos-de-empresa/${props.tipo.id}/areas/${props.area.id}`,
);
const form = useForm({
    nome: props.area.nome,
    descricao: props.area.descricao ?? '',
});

async function excluir(): Promise<void> {
    const ok = await confirmar({
        titulo: `Excluir a área ${props.area.nome}?`,
        descricao:
            'Só dá para excluir sem empresas com esta área. O que a área sobrepõe sai junto.',
        confirmar: 'Excluir',
        perigo: true,
    });

    if (ok) {
        router.delete(base.value);
    }
}
</script>

<template>
    <Head :title="area.nome" />
    <CabecalhoDaPagina
        :sobretitulo="`Tipos de empresa › ${tipo.nome} › Área de atuação`"
        :titulo="area.nome"
        :descricao="area.descricao ?? undefined"
    >
        <template #acoes>
            <Button variant="outline" as-child
                ><Link :href="`/tipos-de-empresa/${tipo.id}`"
                    >Voltar ao tipo {{ tipo.nome }}</Link
                ></Button
            >
            <Button v-if="administrador" variant="outline" @click="excluir"
                ><Trash2 /> Excluir</Button
            >
        </template>
    </CabecalhoDaPagina>
    <InputError :message="pagina.props.errors?.area as string | undefined" />

    <section class="space-y-3">
        <div>
            <h2 class="text-lg font-semibold">O que a área sobrepõe</h2>
            <p class="text-sm text-muted-foreground">
                Sem sobrepor, vale o que o tipo {{ tipo.nome }} preencheu (ou o
                padrão do item). Sobreponha só o que muda nesta área.
            </p>
        </div>
        <ConfiguracaoDosItens
            :blocos="configuracao"
            :endereco="`${base}/configuracao`"
            nivel="area"
            :pode-editar="administrador"
        />
    </section>

    <CardDeSecao titulo="Empresas com esta área" sem-padding>
        <ul v-if="empresas.length" class="divide-y divide-border text-sm">
            <li v-for="e in empresas" :key="e.id" class="px-5 py-2.5">
                <Link :href="`/empresas/${e.id}`" class="hover:text-primary">{{
                    e.nome
                }}</Link>
                <span class="ml-2 font-mono text-xs text-muted-foreground">{{
                    e.codigo
                }}</span>
            </li>
        </ul>
        <p v-else class="px-5 py-4 text-sm text-muted-foreground">
            Nenhuma empresa escolheu esta área.
        </p>
    </CardDeSecao>

    <CardDeSecao titulo="Dados da área">
        <form
            class="grid max-w-2xl gap-4"
            @submit.prevent="form.put(base, { preserveScroll: true })"
        >
            <Campo rotulo="Nome" para="area-nome" :erro="form.errors.nome">
                <Input
                    id="area-nome"
                    v-model="form.nome"
                    required
                    maxlength="80"
                    :disabled="!administrador"
                />
            </Campo>
            <Campo rotulo="Descrição (opcional)" para="area-descricao">
                <Input
                    id="area-descricao"
                    v-model="form.descricao"
                    :disabled="!administrador"
                />
            </Campo>
            <Button
                v-if="administrador"
                type="submit"
                class="w-fit"
                :disabled="form.processing"
                >Salvar</Button
            >
        </form>
    </CardDeSecao>
</template>
