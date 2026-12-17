<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import { dataEHora } from '@/lib/estilos';

/**
 * Empresas › a empresa › Sistemas › Painel do Conectus › Números: espelho somente leitura. A empresa
 * adiciona, conecta, muda o modo (Teste ou Produção) e exclui os números em Conectus ›
 * Configurações › Números de WhatsApp, até o limite, com o provedor do Conectus.
 */
type Numero = {
    id: number;
    nome: string;
    telefone: string | null;
    driver: string;
    ativo: boolean;
    conectado: boolean | null;
    situacao_detalhe: string | null;
    unidade_id: number;
    unidade: string;
    modo: 'teste' | 'producao';
    celular_de_teste: string | null;
    verificado_em: string | null;
    excluido_em: string | null;
};

defineProps<{
    painel: string;
    /** O painel do Conectus inteiro (Sistemas › Conectus), para o aviso do provedor. */
    painelDoSistema: string | null;
    dados: {
        numeros: Numero[];
        provedorConfigurado: boolean;
        limite_de_numeros: number;
    };
}>();
</script>

<template>
    <CardDeSecao
        titulo="Números de WhatsApp"
        :descricao="`Espelho somente leitura. A empresa adiciona, conecta, muda o modo (Teste ou Produção) e exclui os números em Conectus › Configurações › Números de WhatsApp, até ${dados.limite_de_numeros} número(s), com o provedor do Conectus.`"
        sem-padding
    >
        <p
            v-if="!dados.provedorConfigurado"
            class="border-b border-border bg-aviso-suave px-5 py-3 text-sm text-aviso"
            data-test="sem-provedor"
        >
            O provedor do WhatsApp do Conectus ainda não foi configurado: a
            empresa não consegue adicionar números.
            <Link
                v-if="painelDoSistema"
                :href="`${painelDoSistema}?aba=provedor`"
                class="font-medium underline underline-offset-2"
                >Configurar</Link
            >
        </p>
        <p
            v-if="!dados.numeros.length"
            class="px-5 py-4 text-sm text-muted-foreground"
        >
            A empresa ainda não tem números.
        </p>
        <div
            v-for="n in dados.numeros"
            :key="n.id"
            class="border-b border-border p-5 text-sm last:border-b-0"
            data-test="numero-espelho"
        >
            <p class="font-semibold break-words">
                <Link
                    :href="`${painel}/numeros/${n.id}`"
                    class="text-primary hover:underline"
                    >{{ n.nome }}</Link
                >
                <span class="font-normal text-muted-foreground">
                    · {{ n.unidade }}</span
                >
                <span
                    v-if="n.excluido_em"
                    class="ml-2 rounded-full bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground"
                    >Excluído pela empresa</span
                >
                <span
                    v-else
                    :class="[
                        'ml-2 rounded-full px-2 py-0.5 text-xs font-medium',
                        n.modo === 'teste'
                            ? 'bg-aviso-suave text-aviso'
                            : 'bg-money-income/10 text-money-income',
                    ]"
                    >{{
                        n.modo === 'teste'
                            ? `Teste${n.celular_de_teste ? ` · ${n.celular_de_teste}` : ' · sem celular'}`
                            : 'Produção'
                    }}</span
                >
            </p>
            <p class="text-muted-foreground">
                {{ n.telefone ?? 'Sem telefone' }} ·
                <span
                    :class="
                        n.conectado
                            ? 'text-money-income'
                            : n.conectado === false
                              ? 'text-destructive'
                              : ''
                    "
                >
                    {{
                        n.conectado === null
                            ? 'Nunca verificado'
                            : n.conectado
                              ? 'Conectado'
                              : 'Sem conexão'
                    }}
                </span>
                <span v-if="n.verificado_em">
                    ({{ dataEHora(n.verificado_em) }})</span
                >
                · {{ n.ativo ? 'Ativo' : 'Inativo' }}
            </p>
        </div>
    </CardDeSecao>
</template>
