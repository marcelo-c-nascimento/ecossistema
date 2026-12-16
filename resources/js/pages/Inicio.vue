<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import { classeDaTabela, dataEHora } from '@/lib/estilos';
import type { Registro } from '@/types/ecossistema';

defineProps<{
    totais: {
        empresasAtivas: number;
        empresasSuspensas: number;
        sistemas: number;
        tipos: number;
    };
    sistemas: { id: number; nome: string; papeis: string[]; empresas: number }[];
    registros: Registro[];
}>();
</script>

<template>
    <Head title="Início" />
    <CabecalhoDaPagina
        sobretitulo="Ecossistema MarkCel"
        titulo="Início"
        descricao="O lugar único de controle de todos os sistemas da MarkCel: empresas clientes, sistemas, tipos de empresa e a equipe."
    />

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Link
            href="/empresas"
            class="rounded-lg border border-border bg-card p-5 hover:border-primary"
        >
            <p class="text-xs text-muted-foreground uppercase">
                Empresas ativas
            </p>
            <p class="text-3xl font-semibold" data-test="total-empresas">
                {{ totais.empresasAtivas }}
            </p>
            <p
                v-if="totais.empresasSuspensas"
                class="text-xs text-muted-foreground"
            >
                e {{ totais.empresasSuspensas }} suspensa(s)
            </p>
        </Link>
        <Link
            href="/sistemas"
            class="rounded-lg border border-border bg-card p-5 hover:border-primary"
        >
            <p class="text-xs text-muted-foreground uppercase">Sistemas</p>
            <p class="text-3xl font-semibold">{{ totais.sistemas }}</p>
            <p class="text-xs text-muted-foreground">
                sistemas, subsistemas e serviços
            </p>
        </Link>
        <Link
            href="/tipos-de-empresa"
            class="rounded-lg border border-border bg-card p-5 hover:border-primary"
        >
            <p class="text-xs text-muted-foreground uppercase">
                Tipos de empresa
            </p>
            <p class="text-3xl font-semibold">{{ totais.tipos }}</p>
        </Link>
        <Link
            href="/registros"
            class="rounded-lg border border-border bg-card p-5 hover:border-primary"
        >
            <p class="text-xs text-muted-foreground uppercase">Registros</p>
            <p class="text-sm text-muted-foreground">
                Toda ação fica registrada: quem, quando e o quê.
            </p>
        </Link>
    </div>

    <CardDeSecao
        titulo="Quem tem cada sistema"
        descricao="Empresas com o item ligado (contratado ou ligado dentro de outro sistema)."
        sem-padding
    >
        <table :class="classeDaTabela">
            <thead>
                <tr>
                    <th>Sistema</th>
                    <th>Marcado como</th>
                    <th>Empresas</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="s in sistemas" :key="s.id">
                    <td>
                        <Link
                            :href="`/sistemas/${s.id}`"
                            class="font-medium hover:text-primary"
                            >{{ s.nome }}</Link
                        >
                    </td>
                    <td class="text-muted-foreground">
                        {{ s.papeis.join(', ') }}
                    </td>
                    <td class="tabular-nums">{{ s.empresas }}</td>
                </tr>
            </tbody>
        </table>
    </CardDeSecao>

    <CardDeSecao titulo="Últimas ações" sem-padding>
        <template #acao>
            <Link href="/registros" class="text-sm text-primary hover:underline"
                >Ver todos os registros</Link
            >
        </template>
        <table v-if="registros.length" :class="classeDaTabela">
            <tbody>
                <tr v-for="r in registros" :key="r.id">
                    <td class="whitespace-nowrap tabular-nums">
                        {{ dataEHora(r.quando) }}
                    </td>
                    <td class="whitespace-nowrap">{{ r.autor }}</td>
                    <td>{{ r.descricao }}</td>
                </tr>
            </tbody>
        </table>
        <p v-else class="px-5 py-4 text-sm text-muted-foreground">
            Nenhuma ação ainda.
        </p>
    </CardDeSecao>
</template>
