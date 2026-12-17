<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    CircleDashed,
    LoaderCircle,
    RotateCcw,
    Undo2,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { dataEHora } from '@/lib/estilos';
import { cn } from '@/lib/utils';
import type { ConversaoDeDemonstracao } from '@/types/ecossistema';

/**
 * Os passos de uma conversão em demonstração (ou da volta), por sistema, como na ativação e na
 * exclusão. A ficha da empresa se atualiza sozinha enquanto houver passo em andamento (o selo
 * "Demonstração" acompanha); parou: mostra onde e o "Tentar de novo".
 */
const props = defineProps<{
    conversao: ConversaoDeDemonstracao;
    podeEditar: boolean;
}>();

function tentarDeNovo(): void {
    router.post(
        `/conversoes/${props.conversao.id}/tentar-de-novo`,
        {},
        { preserveScroll: true },
    );
}

type Passo = ConversaoDeDemonstracao['passos'][number];

function icone(passo: Passo) {
    return {
        pendente: CircleDashed,
        em_andamento: LoaderCircle,
        feito: CircleCheck,
        falhou: CircleAlert,
        desfeito: Undo2,
    }[passo.situacao];
}

function cor(passo: Passo): string {
    return {
        pendente: 'text-muted-foreground',
        em_andamento: 'text-primary animate-spin',
        feito: 'text-money-income',
        falhou: 'text-destructive',
        desfeito: 'text-aviso',
    }[passo.situacao];
}
</script>

<template>
    <div
        class="min-w-0 rounded-md border border-aviso/30"
        data-test="progresso-da-demonstracao"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-3 py-2"
        >
            <p class="min-w-0 text-sm font-medium break-words">
                {{ conversao.descricao }}
                <span
                    class="ml-2 text-xs text-muted-foreground"
                    data-test="demonstracao-situacao"
                >
                    {{
                        conversao.situacao === 'falhou'
                            ? 'Parou'
                            : conversao.situacao === 'feita'
                              ? 'Feita'
                              : 'Em andamento'
                    }}
                    · {{ dataEHora(conversao.iniciadaEm) }}
                </span>
            </p>
            <Button
                v-if="podeEditar && conversao.podeTentarDeNovo"
                size="sm"
                variant="outline"
                data-test="demonstracao-tentar-de-novo"
                @click="tentarDeNovo"
                ><RotateCcw /> Tentar de novo</Button
            >
        </div>
        <ol class="divide-y divide-border">
            <li
                v-for="p in conversao.passos"
                :key="p.chave"
                class="flex items-start gap-3 px-3 py-2 text-sm"
                :data-test="`demonstracao-passo-${p.chave}`"
            >
                <component
                    :is="icone(p)"
                    :class="cn('mt-0.5 size-4 shrink-0', cor(p))"
                    aria-hidden="true"
                />
                <span class="min-w-0 flex-1">
                    <span class="font-medium break-words">{{ p.nome }}</span>
                    <span class="ml-2 text-xs text-muted-foreground">{{
                        p.rotulo
                    }}</span>
                    <span
                        v-if="p.mensagem"
                        class="block text-xs break-words text-muted-foreground"
                        >{{ p.mensagem }}</span
                    >
                </span>
            </li>
        </ol>
    </div>
</template>
