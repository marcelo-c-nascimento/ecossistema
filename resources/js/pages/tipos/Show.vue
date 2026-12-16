<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import ConfiguracaoDosItens from '@/components/ecossistema/ConfiguracaoDosItens.vue';
import FormularioDoTipo from '@/components/ecossistema/FormularioDoTipo.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirmar } from '@/lib/confirmar';
import { classeDaTabela } from '@/lib/estilos';
import type { ConfiguracaoDoSistema } from '@/types/ecossistema';

const props = defineProps<{
    tipo: { id: number; nome: string; codigo: string; descricao: string | null };
    areas: {
        id: number;
        nome: string;
        descricao: string | null;
        empresas: number;
        sobrepostos: number;
    }[];
    configuracao: ConfiguracaoDoSistema[];
    empresas: { id: number; nome: string; codigo: string; situacao: string }[];
}>();

const pagina = usePage();
const administrador = computed(
    () => !!pagina.props.auth.usuario?.administrador,
);
const novaArea = useForm({ nome: '', descricao: '' });

function incluirArea(): void {
    novaArea.post(`/tipos-de-empresa/${props.tipo.id}/areas`, {
        preserveScroll: true,
        onSuccess: () => novaArea.reset(),
    });
}

async function excluir(): Promise<void> {
    const ok = await confirmar({
        titulo: `Excluir o tipo ${props.tipo.nome}?`,
        descricao:
            'Só dá para excluir sem empresas deste tipo. As áreas de atuação e tudo o que o tipo preencheu saem junto.',
        confirmar: 'Excluir',
        perigo: true,
    });

    if (ok) {
        router.delete(`/tipos-de-empresa/${props.tipo.id}`);
    }
}
</script>

<template>
    <Head :title="tipo.nome" />
    <CabecalhoDaPagina
        sobretitulo="Tipos de empresa"
        :titulo="tipo.nome"
        :descricao="tipo.descricao ?? undefined"
    >
        <template v-if="administrador" #acoes>
            <Button variant="outline" @click="excluir"
                ><Trash2 /> Excluir</Button
            >
        </template>
    </CabecalhoDaPagina>
    <InputError :message="pagina.props.errors?.tipo as string | undefined" />

    <CardDeSecao
        titulo="Áreas de atuação"
        descricao="Cada área pode sobrepor itens do tipo (abra a área). A empresa escolhe as áreas dela."
        sem-padding
    >
        <table v-if="areas.length" :class="classeDaTabela">
            <thead>
                <tr>
                    <th>Área</th>
                    <th>Itens sobrepostos</th>
                    <th>Empresas</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="a in areas" :key="a.id">
                    <td>
                        <Link
                            :href="`/tipos-de-empresa/${tipo.id}/areas/${a.id}`"
                            class="font-medium hover:text-primary"
                            >{{ a.nome }}</Link
                        >
                        <span
                            v-if="a.descricao"
                            class="block text-xs text-muted-foreground"
                            >{{ a.descricao }}</span
                        >
                    </td>
                    <td class="tabular-nums">{{ a.sobrepostos }}</td>
                    <td class="tabular-nums">{{ a.empresas }}</td>
                </tr>
            </tbody>
        </table>
        <p v-else class="px-5 py-4 text-sm text-muted-foreground">
            Nenhuma área de atuação.
        </p>
        <form
            v-if="administrador"
            class="grid gap-3 border-t border-border p-5 sm:grid-cols-[1fr_2fr_auto] sm:items-end"
            @submit.prevent="incluirArea"
        >
            <Campo
                rotulo="Nova área"
                para="area-nome"
                :erro="novaArea.errors.nome"
            >
                <Input
                    id="area-nome"
                    v-model="novaArea.nome"
                    required
                    maxlength="80"
                />
            </Campo>
            <Campo rotulo="Descrição (opcional)" para="area-descricao">
                <Input id="area-descricao" v-model="novaArea.descricao" />
            </Campo>
            <Button type="submit" :disabled="novaArea.processing"
                ><Plus /> Incluir área</Button
            >
        </form>
    </CardDeSecao>

    <section class="space-y-3">
        <div>
            <h2 class="text-lg font-semibold">Configuração do tipo</h2>
            <p class="text-sm text-muted-foreground">
                O que este tipo preenche nos itens que cada sistema declara. O
                que não for preenchido usa o padrão do item.
            </p>
        </div>
        <ConfiguracaoDosItens
            :blocos="configuracao"
            :endereco="`/tipos-de-empresa/${tipo.id}/configuracao`"
            nivel="tipo"
            :pode-editar="administrador"
        />
    </section>

    <CardDeSecao titulo="Empresas deste tipo" sem-padding>
        <ul v-if="empresas.length" class="divide-y divide-border text-sm">
            <li v-for="e in empresas" :key="e.id" class="px-5 py-2.5">
                <Link :href="`/empresas/${e.id}`" class="hover:text-primary">{{
                    e.nome
                }}</Link>
                <span class="ml-2 font-mono text-xs text-muted-foreground">{{
                    e.codigo
                }}</span>
                <span
                    v-if="e.situacao !== 'Ativa'"
                    class="ml-2 text-xs text-muted-foreground"
                    >({{ e.situacao }})</span
                >
            </li>
        </ul>
        <p v-else class="px-5 py-4 text-sm text-muted-foreground">
            Nenhuma empresa deste tipo.
        </p>
    </CardDeSecao>

    <CardDeSecao titulo="Dados do tipo">
        <FormularioDoTipo
            :key="`${tipo.nome}-${tipo.codigo}`"
            :tipo="tipo"
            :somente-leitura="!administrador"
        />
    </CardDeSecao>
</template>
