<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    CircleDashed,
    FlaskConical,
    LoaderCircle,
    Play,
    RotateCcw,
    ShieldCheck,
    SlidersHorizontal,
    Undo2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { usarParteDaBarra } from '@/components/base/barraUnica';
import Campo from '@/components/base/Campo.vue';
import AdministradoresDaEmpresa from '@/components/ecossistema/AdministradoresDaEmpresa.vue';
import JanelaDaDemonstracao from '@/components/ecossistema/JanelaDaDemonstracao.vue';
import ProgressoDaDemonstracao from '@/components/ecossistema/ProgressoDaDemonstracao.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dataEHora } from '@/lib/estilos';
import { cn } from '@/lib/utils';
import type {
    ContratacaoNaTela,
    PassoDaAtivacao,
    SistemaNaTela,
} from '@/types/ecossistema';

/**
 * Uma contratação dentro da ficha da empresa: o identificador no sistema e a demonstração
 * (antes da ativação, a caixa que grava pela barra da tela; depois, ou no sistema ligado do jeito antigo, os
 * botões "Converter em demonstração" e "Tirar da demonstração", com os passos ao vivo), a
 * ativação em um passo (com a situação de cada passo e o "Tentar de novo"), o endereço de acesso,
 * os administradores (depois de ativada, quando o sistema os tem) e os módulos (liga e desliga).
 */
const props = defineProps<{
    empresaId: number;
    /** O código da empresa (a confirmação da demonstração). */
    codigoDaEmpresa?: string;
    contratacao: ContratacaoNaTela;
    sistema: SistemaNaTela;
    tipo: 'sistema' | 'subsistema' | 'servico';
    /** O sistema onde roda (subsistema e serviço). */
    hospedeiro?: { nome: string; ativado: boolean; temApi: boolean };
    podeEditar: boolean;
}>();

const c = computed(() => props.contratacao);
const base = computed(
    () => `/empresas/${props.empresaId}/sistemas/${props.contratacao.id}`,
);
const prefixo = computed(() => `contratacao-${props.contratacao.id}`);
const temIdentificador = computed(() => props.tipo !== 'servico');
/**
 * A caixa "Demonstração" (antes da ativação, só no sistema principal; o subsistema acompanha). Na
 * ligada do jeito antigo, a demonstração é a que a empresa tem lá: muda pelos botões.
 */
const mostraCaixaDaDemonstracao = computed(
    () =>
        props.tipo === 'sistema' &&
        c.value.antesDaAtivacao &&
        c.value.situacao !== 'antiga' &&
        props.podeEditar,
);
const janelaDaDemonstracao = ref(false);
const convertendo = computed(
    () => c.value.conversao?.situacao === 'em_andamento',
);
const pedeAdministrador = computed(
    () =>
        props.tipo === 'sistema' &&
        props.sistema.pedeAdministrador &&
        c.value.situacao !== 'antiga',
);
const ativando = computed(
    () =>
        c.value.situacao === 'em_andamento' ||
        c.value.ativacao?.situacao === 'em_andamento',
);
const podeAtivar = computed(
    () =>
        props.podeEditar &&
        c.value.ligado &&
        c.value.antesDaAtivacao &&
        c.value.situacao !== 'falhou' &&
        !ativando.value,
);
/** O que falta para ativar (a tela explica em vez de deixar o botão falhar). */
const falta = computed<string | null>(() => {
    const comApi =
        props.tipo === 'servico'
            ? props.hospedeiro?.temApi
            : props.sistema.temApi;

    if (!comApi) {
        const nome =
            props.tipo === 'servico'
                ? props.hospedeiro?.nome
                : props.sistema.nome;

        return `Preencha o endereço e o segredo da API de ${nome} (Sistemas › ${nome} › Conexão com o sistema).`;
    }

    if (props.hospedeiro && !props.hospedeiro.ativado) {
        return `Ative ${props.hospedeiro.nome} primeiro.`;
    }

    return null;
});

const form = useForm({
    identificador:
        props.contratacao.identificador ?? props.contratacao.sugestao ?? '',
    demonstracao: props.contratacao.demonstracao,
    // O que foi salvo antes ("Salvar") volta preenchido e vai no "Ativar".
    administrador: {
        nome: props.contratacao.administrador?.nome ?? '',
        email: props.contratacao.administrador?.email ?? '',
    },
});

/** Antes da ativação, o identificador, a demonstração e o administrador gravam pela barra da tela. */
const temOQueSalvar = computed(
    () =>
        props.podeEditar &&
        (mostraCaixaDaDemonstracao.value ||
            (temIdentificador.value &&
                c.value.antesDaAtivacao &&
                c.value.situacao !== 'antiga')),
);

function salvar(): Promise<boolean> {
    return new Promise((resolve) => {
        let gravou = false;
        form.transform((d) => ({
            identificador: d.identificador,
            demonstracao: d.demonstracao,
            ...(pedeAdministrador.value
                ? { administrador: d.administrador }
                : {}),
        })).put(base.value, {
            preserveScroll: true,
            onSuccess: () => {
                gravou = true;
                form.defaults();
            },
            onFinish: () => resolve(gravou),
        });
    });
}

function descartar(): void {
    form.reset();
    form.clearErrors();
}

usarParteDaBarra({
    ativa: () => temOQueSalvar.value,
    alterado: () => form.isDirty,
    processando: () => form.processing,
    salvar,
    descartar,
});

const mostraAdministradores = computed(
    () =>
        props.tipo === 'sistema' &&
        c.value.situacao === 'ativada' &&
        props.sistema.temAdministradores,
);

function ativar(): void {
    form.transform((d) => d).post(`${base.value}/ativar`, {
        preserveScroll: true,
    });
}

function tentarDeNovo(): void {
    router.post(`${base.value}/tentar-de-novo`, {}, { preserveScroll: true });
}

function ligarModulo(chave: string, ligado: boolean): void {
    router.put(
        `${base.value}/modulos/${chave}`,
        { ligado },
        { preserveScroll: true },
    );
}

const corDaSituacao = computed(
    () =>
        ({
            ativada: 'success',
            antiga: 'neutral',
            em_andamento: 'soft',
            falhou: 'danger',
            nao_ativada: 'secondary',
        })[c.value.situacao] as
            | 'success'
            | 'neutral'
            | 'soft'
            | 'danger'
            | 'secondary',
);

function iconeDoPasso(passo: PassoDaAtivacao) {
    return {
        pendente: CircleDashed,
        em_andamento: LoaderCircle,
        feito: CircleCheck,
        falhou: CircleAlert,
        desfeito: Undo2,
    }[passo.situacao];
}

function corDoPasso(passo: PassoDaAtivacao): string {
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
    <div class="space-y-4" :data-test="prefixo">
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <Badge :variant="corDaSituacao" data-test="situacao-da-ativacao">{{
                c.situacaoRotulo
            }}</Badge>
            <Badge
                v-if="c.demonstracao"
                variant="warning"
                data-test="selo-demonstracao"
                >Demonstração</Badge
            >
            <span v-if="c.ativadaEm" class="text-xs text-muted-foreground"
                >ativada em {{ dataEHora(c.ativadaEm) }}</span
            >
            <span
                v-if="c.situacao === 'antiga'"
                class="text-xs text-muted-foreground"
                >Já existe no sistema, ligada à mão. Ativar adota a empresa
                (nada do que é dela é apagado).</span
            >
            <Button
                v-if="c.painel"
                as-child
                size="sm"
                variant="outline"
                class="ml-auto"
                data-test="abrir-painel"
                ><Link :href="c.painel"
                    ><SlidersHorizontal /> Painel do {{ sistema.nome }}</Link
                ></Button
            >
        </div>

        <p
            v-if="c.erroNoEnvio"
            class="rounded-md border border-aviso/30 bg-aviso-suave px-3 py-2 text-sm"
        >
            O último envio ao sistema não chegou: {{ c.erroNoEnvio }}
        </p>

        <div
            v-if="temIdentificador || pedeAdministrador"
            class="grid gap-4 sm:grid-cols-2"
        >
            <Campo
                v-if="temIdentificador"
                rotulo="Identificador no sistema"
                :para="`${prefixo}-identificador`"
                :erro="form.errors.identificador"
                :ajuda="
                    c.antesDaAtivacao
                        ? `Como ${sistema.nome} chama a empresa (no endereço e no banco). Minúsculas, números e hífen. Muda só antes da ativação.`
                        : `Como ${sistema.nome} chama a empresa. Não muda depois da ativação.`
                "
            >
                <Input
                    v-if="
                        c.antesDaAtivacao &&
                        podeEditar &&
                        c.situacao !== 'antiga'
                    "
                    :id="`${prefixo}-identificador`"
                    v-model="form.identificador"
                    maxlength="40"
                    class="font-mono"
                    data-test="identificador"
                />
                <p
                    v-else
                    :id="`${prefixo}-identificador`"
                    class="flex h-10 items-center font-mono text-sm"
                    data-test="identificador"
                >
                    {{ c.identificador ?? '—' }}
                </p>
            </Campo>

            <Campo
                v-if="temIdentificador && c.endereco"
                rotulo="Endereço de acesso"
                :para="`${prefixo}-endereco`"
                ajuda="Onde a empresa entra no sistema (abre em nova aba)."
            >
                <a
                    :id="`${prefixo}-endereco`"
                    :href="c.endereco"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="flex min-h-10 items-center text-lg font-medium [overflow-wrap:anywhere] text-primary hover:underline"
                    data-test="endereco"
                    >{{ c.endereco }}</a
                >
            </Campo>

            <fieldset
                v-if="pedeAdministrador && c.antesDaAtivacao && podeEditar"
                class="grid gap-3 sm:col-span-2 sm:grid-cols-2"
            >
                <legend class="mb-1 text-sm font-medium">
                    Primeiro administrador da empresa em {{ sistema.nome }}
                </legend>
                <Campo
                    rotulo="Nome"
                    :para="`${prefixo}-adm-nome`"
                    :erro="form.errors['administrador.nome']"
                >
                    <Input
                        :id="`${prefixo}-adm-nome`"
                        v-model="form.administrador.nome"
                        maxlength="120"
                    />
                </Campo>
                <Campo
                    rotulo="E-mail"
                    :para="`${prefixo}-adm-email`"
                    :erro="form.errors['administrador.email']"
                    ajuda="Recebe o convite para criar a senha."
                >
                    <Input
                        :id="`${prefixo}-adm-email`"
                        v-model="form.administrador.email"
                        type="email"
                    />
                </Campo>
            </fieldset>
        </div>

        <label
            v-if="mostraCaixaDaDemonstracao"
            class="flex items-start gap-3 rounded-md border border-border p-3 text-sm"
        >
            <input
                v-model="form.demonstracao"
                type="checkbox"
                class="mt-0.5 size-4 accent-primary"
                data-test="demonstracao"
            />
            <span>
                <span class="font-medium">Demonstração</span>
                <span class="block text-xs text-muted-foreground">
                    A empresa nasce com uma base de dados falsos. Enquanto
                    estiver ligada, o sistema mostra uma faixa no alto e a marca
                    "DEMONSTRAÇÃO" em toda a tela, e nunca envia WhatsApp nem
                    e-mail de verdade. Clique em Salvar para gravar (ou ative:
                    vai junto). Depois da ativação, muda pelo botão "Converter
                    em demonstração".
                </span>
            </span>
        </label>

        <div v-if="podeEditar" class="flex flex-wrap items-center gap-2">
            <Button
                v-if="c.podeConverter && !c.demonstracao"
                variant="outline"
                size="sm"
                :disabled="convertendo || ativando"
                data-test="converter-em-demonstracao"
                @click="janelaDaDemonstracao = true"
                ><FlaskConical /> Converter em demonstração</Button
            >
            <Button
                v-if="c.podeConverter && c.demonstracao"
                variant="outline"
                size="sm"
                :disabled="convertendo || ativando"
                data-test="tirar-da-demonstracao"
                @click="janelaDaDemonstracao = true"
                ><ShieldCheck /> Tirar da demonstração</Button
            >
            <Button
                v-if="podeAtivar"
                size="sm"
                :disabled="form.processing || !!falta"
                data-test="ativar"
                @click="ativar"
                ><Play /> Ativar</Button
            >
            <Button
                v-if="c.podeTentarDeNovo"
                size="sm"
                :disabled="!!falta"
                data-test="tentar-de-novo"
                @click="tentarDeNovo"
                ><RotateCcw /> Tentar de novo</Button
            >
            <span
                v-if="falta && c.antesDaAtivacao && c.ligado"
                class="text-xs text-muted-foreground"
                >{{ falta }}</span
            >
        </div>
        <InputError
            :message="
                (form.errors as Record<string, string | undefined>).ativar
            "
        />

        <JanelaDaDemonstracao
            v-if="c.podeConverter && podeEditar && codigoDaEmpresa"
            v-model:aberta="janelaDaDemonstracao"
            :empresa-id="empresaId"
            :codigo="codigoDaEmpresa"
            :contratacao-id="c.id"
            :sistema-nome="sistema.nome"
            :sentido="c.demonstracao ? 'tirar' : 'converter'"
        />
        <ProgressoDaDemonstracao
            v-if="c.conversao"
            :conversao="c.conversao"
            :pode-editar="podeEditar"
        />

        <div
            v-if="c.ativacao"
            class="rounded-md border border-border"
            data-test="passos"
        >
            <p
                class="border-b border-border px-3 py-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                Ativação de {{ dataEHora(c.ativacao.iniciadaEm) }}
            </p>
            <ol class="divide-y divide-border">
                <li
                    v-for="p in c.ativacao.passos"
                    :key="p.chave"
                    class="flex items-start gap-3 px-3 py-2 text-sm"
                    :data-test="`passo-${p.chave}`"
                >
                    <component
                        :is="iconeDoPasso(p)"
                        :class="cn('mt-0.5 size-4 shrink-0', corDoPasso(p))"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="font-medium">{{ p.nome }}</span>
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

        <AdministradoresDaEmpresa
            v-if="mostraAdministradores"
            :empresa-id="empresaId"
            :contratacao-id="c.id"
            :sistema-nome="sistema.nome"
            :pode-editar="podeEditar"
        />

        <div v-if="c.modulos.length" class="space-y-2">
            <p class="text-sm font-medium">Módulos de {{ sistema.nome }}</p>
            <p class="text-xs text-muted-foreground">
                Todos nascem ligados. O módulo desligado some das telas do
                sistema para esta empresa.{{
                    c.situacao === 'ativada'
                        ? ' A mudança vai na hora para o sistema.'
                        : ''
                }}
            </p>
            <ul class="grid gap-2 sm:grid-cols-2">
                <li
                    v-for="m in c.modulos"
                    :key="m.chave"
                    class="flex items-start gap-3 rounded-md border border-border px-3 py-2"
                    :data-test="`modulo-${m.chave}`"
                >
                    <input
                        :id="`${prefixo}-modulo-${m.chave}`"
                        type="checkbox"
                        class="mt-0.5 size-4 shrink-0 accent-primary"
                        :checked="m.ligado"
                        :disabled="!podeEditar || ativando"
                        @change="
                            ligarModulo(
                                m.chave,
                                ($event.target as HTMLInputElement).checked,
                            )
                        "
                    />
                    <label
                        :for="`${prefixo}-modulo-${m.chave}`"
                        class="min-w-0 text-sm"
                    >
                        <span class="font-medium">{{ m.nome }}</span>
                        <span
                            v-if="m.descricao"
                            class="block text-xs text-muted-foreground"
                            >{{ m.descricao }}</span
                        >
                    </label>
                </li>
            </ul>
        </div>
    </div>
</template>
