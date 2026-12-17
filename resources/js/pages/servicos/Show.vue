<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';

/**
 * A entrada de um Serviço no grupo "Serviços" do menu que ainda não tem tela de operação aqui.
 * Suporte e Enfeites têm as telas próprias (servicos/suporte e servicos/Enfeites).
 */
defineProps<{
    servico: {
        id: number;
        nome: string;
        codigo: string;
        descricao: string | null;
        ligaEm: string[];
        empresas: number;
    };
}>();
</script>

<template>
    <Head :title="servico.nome" />
    <CabecalhoDaPagina
        sobretitulo="Serviços"
        :titulo="servico.nome"
        :descricao="servico.descricao ?? undefined"
    />

    <div
        class="flex gap-3 rounded-lg border border-aviso/30 bg-aviso-suave p-4 text-sm"
        data-test="aviso-do-servico"
    >
        <Info class="mt-0.5 size-5 shrink-0 text-aviso" />
        <div class="min-w-0 space-y-1">
            <p class="font-semibold">
                {{ servico.nome }} ainda não tem tela de operação no
                Ecossistema.
            </p>
            <p>Por enquanto, aqui ficam o cadastro e onde ele está ligado.</p>
        </div>
    </div>

    <CardDeSecao titulo="O que já está no Ecossistema">
        <ul class="list-disc space-y-1 pl-5 text-sm">
            <li>
                O cadastro de {{ servico.nome }} (marcado como Serviço), em
                <Link
                    :href="`/sistemas/${servico.id}`"
                    class="text-primary hover:underline"
                    >Sistemas › {{ servico.nome }}</Link
                >.
            </li>
            <li>
                Pode ser ligado dentro de:
                {{ servico.ligaEm.length ? servico.ligaEm.join(', ') : '—' }}.
            </li>
            <li>
                Empresas com {{ servico.nome }} ligado:
                <strong>{{ servico.empresas }}</strong> (liga e desliga em
                Empresas › a empresa › Sistemas).
            </li>
        </ul>
    </CardDeSecao>
</template>
