<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    CircleDashed,
    LoaderCircle,
    RotateCcw,
    Undo2,
} from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { dataEHora } from '@/lib/estilos';
import { cn } from '@/lib/utils';
import type { Exclusao, PassoDaExclusao } from '@/types/exclusao';

/**
 * Os passos de uma exclusão por sistema, ao vivo (como na ativação). Parou: mostra onde e o
 * "Tentar de novo". Terminou: a empresa excluída volta para a lista; o sistema tirado some da ficha.
 */
const props = defineProps<{
    exclusao: Exclusao;
    podeEditar: boolean;
}>();

const http = useHttp();
const atual = ref<Exclusao>(props.exclusao);
let relogio: ReturnType<typeof setInterval> | null = null;

watch(
    () => props.exclusao,
    (nova) => {
        atual.value = nova;
    },
);

async function consultar(): Promise<void> {
    try {
        atual.value = (await http.get(
            `/exclusoes/${atual.value.id}`,
        )) as Exclusao;
    } catch {
        return;
    }

    if (atual.value.situacao === 'feita') {
        parar();

        if (atual.value.alvo === 'empresa') {
            router.visit('/empresas');
        } else {
            router.reload();
        }
    } else if (atual.value.situacao !== 'em_andamento') {
        parar();
        router.reload({ only: ['sistemas', 'registros', 'exclusao'] });
    }
}

function parar(): void {
    if (relogio) {
        clearInterval(relogio);
        relogio = null;
    }
}

watch(
    () => atual.value.situacao,
    (situacao) => {
        if (situacao === 'em_andamento' && !relogio) {
            relogio = setInterval(consultar, 2000);
        }
    },
    { immediate: true },
);
onBeforeUnmount(parar);

function tentarDeNovo(): void {
    router.post(
        `/exclusoes/${atual.value.id}/tentar-de-novo`,
        {},
        { preserveScroll: true },
    );
}

function icone(passo: PassoDaExclusao) {
    return {
        pendente: CircleDashed,
        em_andamento: LoaderCircle,
        feito: CircleCheck,
        falhou: CircleAlert,
        desfeito: Undo2,
    }[passo.situacao];
}

function cor(passo: PassoDaExclusao): string {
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
        class="min-w-0 rounded-lg border border-destructive/30 bg-card"
        data-test="progresso-da-exclusao"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-3"
        >
            <p class="min-w-0 text-sm font-medium break-words">
                {{ atual.descricao }}
                <span class="ml-2 text-xs text-muted-foreground">
                    {{
                        atual.situacao === 'falhou'
                            ? 'Parou'
                            : atual.situacao === 'feita'
                              ? 'Feita'
                              : 'Em andamento'
                    }}
                    · {{ dataEHora(atual.iniciadaEm) }}
                </span>
            </p>
            <Button
                v-if="podeEditar && atual.podeTentarDeNovo"
                size="sm"
                variant="outline"
                data-test="exclusao-tentar-de-novo"
                @click="tentarDeNovo"
                ><RotateCcw /> Tentar de novo</Button
            >
        </div>
        <p
            v-if="!atual.passos.length"
            class="px-4 py-3 text-sm text-muted-foreground"
        >
            Nada ativado: sai só do Ecossistema.
        </p>
        <ol class="divide-y divide-border">
            <li
                v-for="p in atual.passos"
                :key="p.chave"
                class="flex items-start gap-3 px-4 py-2 text-sm"
                :data-test="`exclusao-passo-${p.chave}`"
            >
                <component
                    :is="icone(p)"
                    :class="cn('mt-0.5 size-4 shrink-0', cor(p))"
                    aria-hidden="true"
                />
                <span class="min-w-0 flex-1">
                    <span class="text-xs text-muted-foreground"
                        >{{ p.sistema }} ·
                    </span>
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
