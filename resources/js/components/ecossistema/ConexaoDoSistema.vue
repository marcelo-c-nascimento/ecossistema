<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { PlugZap } from '@lucide/vue';
import { ref } from 'vue';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import { usarParteDaBarra } from '@/components/base/barraUnica';
import Campo from '@/components/base/Campo.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dataEHora } from '@/lib/estilos';

/**
 * A conexão com a API de provisionamento do sistema: o endereço, o segredo (cifrado; nunca volta à
 * tela; em branco mantém o atual) e o "Testar a conexão" (GET estado).
 */
const props = defineProps<{
    sistema: {
        id: number;
        nome: string;
        endereco_da_api: string | null;
        temSegredo: boolean;
        pede_administrador: boolean;
        e_sistema: boolean;
        estado: {
            versao: string | null;
            servicos: string[];
            subsistemas: string[];
            caracteristicas: Record<string, unknown>;
        } | null;
        estadoLidoEm: string | null;
    };
    podeEditar: boolean;
}>();

const conexao = useForm({
    endereco_da_api: props.sistema.endereco_da_api ?? '',
    segredo_da_api: '',
    pede_administrador: props.sistema.pede_administrador,
});
const testando = ref(false);
// No atributo estático, o "//" confunde a checagem de tipos do vue-tsc.
const exemploDeEndereco = 'https://exemplo.com.br/ecossistema/v1';

function salvar(): Promise<boolean> {
    return new Promise((resolve) => {
        let gravou = false;
        conexao.put(`/sistemas/${props.sistema.id}/conexao`, {
            preserveScroll: true,
            onSuccess: () => {
                gravou = true;
                conexao.reset('segredo_da_api');
                conexao.defaults();
            },
            onFinish: () => resolve(gravou),
        });
    });
}

function descartar(): void {
    conexao.reset();
    conexao.clearErrors();
}

/** Na ficha do sistema, a conexão entra na barra única da tela. */
const naBarraDaTela = usarParteDaBarra({
    ativa: () => props.podeEditar,
    alterado: () => conexao.isDirty,
    processando: () => conexao.processing,
    salvar,
    descartar,
});

function testar(): void {
    testando.value = true;
    router.post(
        `/sistemas/${props.sistema.id}/conexao/testar`,
        {},
        { preserveScroll: true, onFinish: () => (testando.value = false) },
    );
}
</script>

<template>
    <form class="grid max-w-3xl gap-4" @submit.prevent="salvar">
        <div class="grid gap-4 sm:grid-cols-2">
            <Campo
                rotulo="Endereço da API"
                para="endereco-da-api"
                :erro="conexao.errors.endereco_da_api"
                ajuda="O endereço da API do Ecossistema no sistema (termina em /ecossistema/v1)."
            >
                <Input
                    id="endereco-da-api"
                    v-model="conexao.endereco_da_api"
                    type="url"
                    maxlength="255"
                    :placeholder="exemploDeEndereco"
                    :disabled="!podeEditar"
                />
            </Campo>
            <Campo
                v-if="podeEditar"
                rotulo="Segredo da API"
                para="segredo-da-api"
                :erro="conexao.errors.segredo_da_api"
                :ajuda="
                    sistema.temSegredo
                        ? 'Guardado e cifrado (não aparece). Em branco, continua o mesmo.'
                        : 'O mesmo segredo configurado no sistema. Fica cifrado e não volta à tela.'
                "
            >
                <Input
                    id="segredo-da-api"
                    v-model="conexao.segredo_da_api"
                    type="password"
                    autocomplete="new-password"
                    maxlength="255"
                    :placeholder="sistema.temSegredo ? '•••••••• guardado' : ''"
                />
            </Campo>
            <Campo v-else rotulo="Segredo da API">
                <p class="flex h-10 items-center text-sm text-muted-foreground">
                    {{
                        sistema.temSegredo
                            ? 'Guardado (cifrado).'
                            : 'Não preenchido.'
                    }}
                </p>
            </Campo>
        </div>

        <label
            v-if="sistema.e_sistema"
            class="flex items-start gap-3 rounded-md border border-border p-3 text-sm"
        >
            <input
                v-model="conexao.pede_administrador"
                type="checkbox"
                class="mt-0.5 size-4 accent-primary"
                :disabled="!podeEditar"
            />
            <span>
                <span class="font-medium"
                    >Pede o primeiro administrador na criação</span
                >
                <span class="block text-xs text-muted-foreground"
                    >Na ativação de uma empresa nova, a tela pede o nome e o
                    e-mail de quem administra a empresa no
                    {{ sistema.nome }} (recebe o convite).</span
                >
            </span>
        </label>

        <div class="flex flex-wrap items-center gap-2">
            <Button
                type="button"
                size="sm"
                variant="outline"
                :disabled="
                    testando || !sistema.endereco_da_api || !sistema.temSegredo
                "
                data-test="testar-conexao"
                @click="testar"
                ><PlugZap /> Testar a conexão</Button
            >
        </div>

        <div
            v-if="sistema.estado"
            class="rounded-md border border-border p-3 text-sm"
        >
            <p class="font-medium">
                O que {{ sistema.nome }} informou
                <span class="text-xs font-normal text-muted-foreground"
                    >em {{ dataEHora(sistema.estadoLidoEm) }}</span
                >
            </p>
            <dl
                class="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-[auto_minmax(0,1fr)] [&_dd]:min-w-0 [&_dd]:[overflow-wrap:anywhere]"
            >
                <dt class="text-muted-foreground">Versão</dt>
                <dd>{{ sistema.estado.versao ?? '—' }}</dd>
                <dt class="text-muted-foreground">Serviços que recebe</dt>
                <dd>
                    {{
                        sistema.estado.servicos.length
                            ? sistema.estado.servicos.join(', ')
                            : '—'
                    }}
                </dd>
                <dt class="text-muted-foreground">Subsistemas que recebe</dt>
                <dd>
                    {{
                        sistema.estado.subsistemas.length
                            ? sistema.estado.subsistemas.join(', ')
                            : '—'
                    }}
                </dd>
            </dl>
        </div>

        <BarraDeAcoes
            v-if="podeEditar && !naBarraDaTela"
            registro="conexão do sistema"
            :alterado="conexao.isDirty"
            :processando="conexao.processing"
            @descartar="descartar"
        />
    </form>
</template>
