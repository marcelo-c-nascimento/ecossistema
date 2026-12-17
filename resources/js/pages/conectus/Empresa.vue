<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, CircleAlert } from '@lucide/vue';
import { computed } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import DadosDoConectus from '@/components/conectus/DadosDoConectus.vue';
import IntegracoesDoConectus from '@/components/conectus/IntegracoesDoConectus.vue';
import NumerosDoConectus from '@/components/conectus/NumerosDoConectus.vue';
import UnidadesDoConectus from '@/components/conectus/UnidadesDoConectus.vue';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * Empresas › a empresa › Sistemas › Painel do Conectus: o que é da empresa no Conectus (era do
 * Painel MarkCel). Cada aba lê só o que mostra; os dados ficam no Conectus.
 */
type Aba = 'dados' | 'unidades' | 'integracoes' | 'numeros';

const props = defineProps<{
    empresa: { id: number; nome: string };
    contratacao: { id: number; identificador: string | null; sistema: string };
    base: string;
    painelDoSistema: string | null;
    aba: Aba;
    dados: Record<string, unknown> | null;
    erro: string | null;
}>();

const pagina = usePage();
const administrador = computed(
    () => !!pagina.props.auth.usuario?.administrador,
);
const abas: { chave: Aba; rotulo: string }[] = [
    { chave: 'dados', rotulo: 'Dados' },
    { chave: 'unidades', rotulo: 'Unidades e ligações' },
    { chave: 'integracoes', rotulo: 'Integrações' },
    { chave: 'numeros', rotulo: 'Números de WhatsApp' },
];
// Cada aba monta o próprio formulário com os dados que chegaram (de novo a cada resposta).
const chave = computed(() => `${props.aba}-${JSON.stringify(props.dados)}`);
</script>

<template>
    <Head :title="`${contratacao.sistema} · ${empresa.nome}`" />
    <CabecalhoDaPagina
        :sobretitulo="`Empresas › ${empresa.nome} › Sistemas`"
        :titulo="`Painel do ${contratacao.sistema}`"
        descricao="O que é desta empresa no sistema. O nome, a situação, os módulos, os serviços e a ligação ficam na ficha da empresa."
    >
        <template #acoes>
            <Button variant="outline" as-child
                ><Link :href="`/empresas/${empresa.id}?aba=sistemas`"
                    ><ArrowLeft /> {{ empresa.nome }}</Link
                ></Button
            >
        </template>
    </CabecalhoDaPagina>

    <nav class="flex flex-wrap gap-1 border-b border-border">
        <Link
            v-for="a in abas"
            :key="a.chave"
            :href="`${base}?aba=${a.chave}`"
            :class="
                cn(
                    '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                    aba === a.chave
                        ? 'border-primary text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground',
                )
            "
            :data-test="`aba-${a.chave}`"
            >{{ a.rotulo }}</Link
        >
    </nav>

    <div
        v-if="erro || !dados"
        class="flex gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm"
        data-test="sem-resposta-do-conectus"
    >
        <CircleAlert class="mt-0.5 size-5 shrink-0 text-destructive" />
        <p class="min-w-0 break-words">
            Não deu para ler os dados de {{ contratacao.sistema }}:
            {{ erro }}
        </p>
    </div>

    <DadosDoConectus
        v-else-if="aba === 'dados'"
        :key="chave"
        :painel="base"
        :pode-editar="administrador"
        :dados="dados as never"
    />
    <UnidadesDoConectus
        v-else-if="aba === 'unidades'"
        :key="chave"
        :painel="base"
        :pode-editar="administrador"
        :dados="dados as never"
    />
    <IntegracoesDoConectus
        v-else-if="aba === 'integracoes'"
        :key="chave"
        :painel="base"
        :pode-editar="administrador"
        :dados="dados as never"
    />
    <NumerosDoConectus
        v-else
        :key="chave"
        :painel="base"
        :painel-do-sistema="painelDoSistema"
        :dados="dados as never"
    />
</template>
