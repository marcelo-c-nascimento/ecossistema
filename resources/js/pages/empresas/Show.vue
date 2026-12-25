<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Ban, CircleAlert, CircleCheck, Play, Plus, Trash2 } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import { criarBarraUnica } from '@/components/base/barraUnica';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import type { DadosDaEmpresa } from '@/components/ecossistema/FormularioDaEmpresa.vue';
import FormularioDaEmpresa from '@/components/ecossistema/FormularioDaEmpresa.vue';
import JanelaDeExclusao from '@/components/ecossistema/JanelaDeExclusao.vue';
import PainelDaContratacao from '@/components/ecossistema/PainelDaContratacao.vue';
import PlataformaNaEmpresa from '@/components/ecossistema/PlataformaNaEmpresa.vue';
import ProgressoDaExclusao from '@/components/ecossistema/ProgressoDaExclusao.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirmar } from '@/lib/confirmar';
import { classeDaTabela, classeDoSelect, dataEHora } from '@/lib/estilos';
import { cn } from '@/lib/utils';
import type {
    ContratacaoNaTela,
    Registro,
    SistemaNaTela,
} from '@/types/ecossistema';
import type { Exclusao } from '@/types/exclusao';

type Aba = 'sistemas' | 'dados' | 'registros';

type Dentro = {
    sistema: SistemaNaTela;
    tipo: 'subsistema' | 'servico';
    contratacao: ContratacaoNaTela | null;
};

type Principal = ContratacaoNaTela & {
    sistema: SistemaNaTela;
    dentro: Dentro[];
};

const props = defineProps<{
    aba: Aba;
    empresa: DadosDaEmpresa & {
        situacao: 'ativa' | 'suspensa';
        suspensa_em: string | null;
        motivo_da_suspensao: string | null;
    };
    sistemas: Principal[];
    sistemasParaContratar: { id: number; nome: string }[];
    registros: Registro[];
    grupos: string[];
    exclusao: Exclusao | null;
}>();

const pagina = usePage();
/** Uma barra só na ficha: o que se grava de cada sistema (antes da ativação) e os dados. */
const barra = criarBarraUnica();
const administrador = computed(
    () => !!pagina.props.auth.usuario?.administrador,
);
const aba = ref<Aba>(props.aba);
const abas: { chave: Aba; rotulo: string }[] = [
    { chave: 'sistemas', rotulo: 'Sistemas' },
    { chave: 'dados', rotulo: 'Dados' },
    { chave: 'registros', rotulo: 'Registros' },
];

function abrir(chave: Aba): void {
    aba.value = chave;
    const url = new URL(window.location.href);
    url.searchParams.set('aba', chave);
    window.history.replaceState(window.history.state, '', url);
}

const base = computed(() => `/empresas/${props.empresa.id}`);
const contratar = useForm({ sistema_id: null as number | null });
const suspensao = useForm({ motivo: '' });
const suspendendo = ref(false);
const erros = computed(
    () => (pagina.props.errors ?? {}) as Record<string, string | undefined>,
);

/** Enquanto houver um passo em andamento, a tela se atualiza sozinha (de leve). */
const emAndamento = computed(() =>
    props.sistemas.some(
        (s) =>
            s.situacao === 'em_andamento' ||
            s.conversao?.situacao === 'em_andamento' ||
            s.dentro.some((d) => d.contratacao?.situacao === 'em_andamento'),
    ),
);
let relogio: ReturnType<typeof setInterval> | null = null;

watch(
    emAndamento,
    (sim) => {
        if (sim && !relogio) {
            relogio = setInterval(
                () =>
                    router.reload({
                        only: ['sistemas', 'registros'],
                    }),
                2000,
            );
        } else if (!sim && relogio) {
            clearInterval(relogio);
            relogio = null;
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => relogio && clearInterval(relogio));

function contratarSistema(): void {
    contratar.post(`${base.value}/sistemas`, {
        preserveScroll: true,
        onSuccess: () => contratar.reset(),
    });
}

async function ligarSistema(c: Principal, ligado: boolean): Promise<void> {
    if (!ligado && c.situacao === 'ativada') {
        const ok = await confirmar({
            titulo: `Desligar ${c.sistema.nome}?`,
            descricao: `${c.sistema.nome} fica suspenso para esta empresa (nada é apagado lá). Para voltar, ligue de novo.`,
            confirmar: 'Desligar',
            perigo: true,
        });

        if (!ok) {
            router.reload({ only: ['sistemas'] });

            return;
        }
    }

    router.put(
        `${base.value}/sistemas/${c.id}/ligado`,
        { ligado },
        { preserveScroll: true },
    );
}

async function ligarDentro(
    c: Principal,
    d: Dentro,
    ligado: boolean,
): Promise<void> {
    if (!ligado && d.contratacao?.situacao === 'ativada') {
        const ok = await confirmar({
            titulo: `Desligar ${d.sistema.nome} em ${c.sistema.nome}?`,
            descricao:
                d.tipo === 'subsistema'
                    ? `A ligação fica desativada nos dois sistemas. Nada é apagado: para voltar, ligue de novo.`
                    : `${c.sistema.nome} recebe o mapa de serviços sem ${d.sistema.nome}.`,
            confirmar: 'Desligar',
            perigo: true,
        });

        if (!ok) {
            router.reload({ only: ['sistemas'] });

            return;
        }
    }

    router.put(
        `${base.value}/sistemas/${c.id}/dentro/${d.sistema.id}`,
        { ligado },
        { preserveScroll: true },
    );
}

/** A janela da exclusão: a empresa inteira (null) ou um sistema ativado dela. */
const excluindo = ref(false);
const excluirContratacao = ref<number | null>(null);

function abrirExclusao(contratacao: number | null): void {
    excluirContratacao.value = contratacao;
    excluindo.value = true;
}

async function tirar(c: Principal): Promise<void> {
    // Ativado: apaga a empresa nesse sistema (e no que está dentro dele), com a confirmação forte.
    if (c.situacao === 'ativada') {
        abrirExclusao(c.id);

        return;
    }

    const ok = await confirmar({
        titulo: `Tirar ${c.sistema.nome} desta empresa?`,
        descricao:
            'Sai do Ecossistema o sistema e o que está ligado dentro dele. Como não foi ativado, nenhum sistema é chamado.',
        confirmar: 'Tirar',
        perigo: true,
    });

    if (ok) {
        router.delete(`${base.value}/sistemas/${c.id}`, {
            preserveScroll: true,
        });
    }
}

function suspender(): void {
    suspensao.put(`${base.value}/suspender`, {
        preserveScroll: true,
        onSuccess: () => {
            suspendendo.value = false;
            suspensao.reset();
        },
    });
}

function hospedeiro(c: Principal) {
    return {
        nome: c.sistema.nome,
        ativado: c.situacao === 'ativada',
        temApi: c.sistema.temApi,
    };
}
</script>

<template>
    <Head :title="empresa.nome" />
    <CabecalhoDaPagina
        sobretitulo="Empresas"
        :titulo="empresa.nome"
        :descricao="`Código ${empresa.codigo}${empresa.grupo ? ` · Grupo ${empresa.grupo}` : ''}`"
    >
        <template #acoes>
            <Badge
                :variant="empresa.situacao === 'ativa' ? 'success' : 'warning'"
                data-test="situacao"
                >{{
                    empresa.situacao === 'ativa' ? 'Ativa' : 'Suspensa'
                }}</Badge
            >
            <template v-if="administrador">
                <Button
                    v-if="empresa.situacao === 'ativa'"
                    variant="outline"
                    @click="suspendendo = !suspendendo"
                    ><Ban /> Suspender</Button
                >
                <Button
                    v-else
                    variant="outline"
                    @click="
                        router.put(
                            `${base}/reativar`,
                            {},
                            { preserveScroll: true },
                        )
                    "
                    ><Play /> Reativar</Button
                >
                <Button
                    variant="outline"
                    data-test="excluir-empresa"
                    @click="abrirExclusao(null)"
                    ><Trash2 /> Excluir</Button
                >
            </template>
        </template>
    </CabecalhoDaPagina>
    <InputError :message="erros.empresa ?? erros.exclusao" />
    <ProgressoDaExclusao
        v-if="exclusao"
        :key="exclusao.id"
        :exclusao="exclusao"
        :pode-editar="administrador"
    />
    <JanelaDeExclusao
        v-if="administrador"
        v-model:aberta="excluindo"
        :empresa-id="empresa.id"
        :codigo="empresa.codigo"
        :contratacao-id="excluirContratacao"
    />

    <div
        v-if="empresa.situacao === 'suspensa'"
        class="rounded-lg border border-aviso/30 bg-aviso-suave p-4 text-sm"
    >
        Suspensa em {{ dataEHora(empresa.suspensa_em) }}:
        {{ empresa.motivo_da_suspensao }}. Os sistemas ativados receberam a
        suspensão.
    </div>

    <div
        v-if="pagina.props.resultados?.length"
        class="rounded-lg border border-border bg-card p-4 text-sm"
        data-test="resultados"
    >
        <p class="mb-2 font-medium">O que cada sistema respondeu</p>
        <ul class="space-y-1">
            <li
                v-for="r in pagina.props.resultados"
                :key="r.sistema"
                class="flex items-start gap-2"
            >
                <CircleCheck
                    v-if="r.ok"
                    class="mt-0.5 size-4 shrink-0 text-money-income"
                />
                <CircleAlert
                    v-else
                    class="mt-0.5 size-4 shrink-0 text-destructive"
                />
                <span><strong>{{ r.sistema }}</strong>: {{ r.mensagem }}</span>
            </li>
        </ul>
    </div>

    <form
        v-if="suspendendo"
        class="grid gap-3 rounded-lg border border-border bg-card p-4 sm:grid-cols-[1fr_auto] sm:items-start"
        @submit.prevent="suspender"
    >
        <Campo
            rotulo="Motivo da suspensão"
            para="motivo"
            :erro="suspensao.errors.motivo"
        >
            <Input
                id="motivo"
                v-model="suspensao.motivo"
                required
                maxlength="255"
            />
        </Campo>
        <Button type="submit" class="sm:mt-5" :disabled="suspensao.processing"
            >Suspender</Button
        >
        <p class="text-xs text-muted-foreground sm:col-span-2">
            O motivo vai para os sistemas ativados, que suspendem a empresa
            neles (nada é apagado).
        </p>
    </form>

    <nav
        class="flex flex-wrap gap-1 border-b border-border"
        aria-label="Abas da empresa"
    >
        <button
            v-for="a in abas"
            :key="a.chave"
            type="button"
            :class="
                cn(
                    '-mb-px border-b-2 px-4 py-2 text-sm whitespace-nowrap',
                    aba === a.chave
                        ? 'border-primary font-semibold text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground',
                )
            "
            :data-test="`aba-${a.chave}`"
            @click="abrir(a.chave)"
        >
            {{ a.rotulo }}
        </button>
    </nav>

    <template v-if="aba === 'sistemas'">
        <p class="text-sm text-muted-foreground">
            Ligar um sistema, subsistema ou serviço e <strong>Ativar</strong>
            faz tudo sozinho nos sistemas (cria ou adota a empresa, liga, gera
            as chaves e testa), mostrando cada passo. Se um passo falha, o que
            foi feito é desfeito e dá para tentar de novo.
        </p>
        <InputError
            :message="
                erros.ligado ??
                erros.ativar ??
                erros.identificador ??
                erros.demonstracao
            "
        />

        <CardDeSecao
            v-for="c in sistemas"
            :key="c.id"
            :titulo="c.sistema.nome"
            :descricao="`Contratado${c.mudouEm ? ` · mudou em ${dataEHora(c.mudouEm)}` : ''}`"
            :data-test="`contratacao-${c.sistema.nome}`"
        >
            <template #acao>
                <label
                    class="inline-flex items-center gap-2 text-sm font-medium"
                >
                    <input
                        type="checkbox"
                        class="size-4 accent-primary"
                        :checked="c.ligado"
                        :disabled="!administrador"
                        @change="
                            ligarSistema(
                                c,
                                ($event.target as HTMLInputElement).checked,
                            )
                        "
                    />
                    {{ c.ligado ? 'Ligado' : 'Desligado' }}
                </label>
                <Button
                    v-if="administrador && c.situacao !== 'em_andamento'"
                    size="sm"
                    variant="ghost"
                    :data-test="`tirar-${c.sistema.nome}`"
                    @click="tirar(c)"
                    ><Trash2 /> Tirar</Button
                >
            </template>

            <PainelDaContratacao
                :key="`${c.id}-${c.situacao}-${c.identificador}`"
                :empresa-id="empresa.id"
                :codigo-da-empresa="empresa.codigo"
                :contratacao="c"
                :sistema="c.sistema"
                tipo="sistema"
                :pode-editar="administrador"
            />
            <PlataformaNaEmpresa
                v-if="c.sistema.temApi && c.identificador"
                :key="`plataforma-${c.id}-${c.situacao}`"
                :empresa-id="empresa.id"
                :contratacao-id="c.id"
                :sistema-id="c.sistema.id"
                :pode-editar="administrador"
            />

            <div class="mt-6 space-y-3 border-t border-border pt-4">
                <p class="text-sm font-medium">
                    Dentro de {{ c.sistema.nome }}
                </p>
                <p
                    v-if="!c.dentro.length"
                    class="text-sm text-muted-foreground"
                >
                    Nenhum subsistema ou serviço pode ser ligado dentro de
                    {{ c.sistema.nome }}.
                </p>
                <div
                    v-for="d in c.dentro"
                    :key="d.sistema.id"
                    class="rounded-md border border-border"
                    :data-test="`dentro-${c.sistema.nome}-${d.sistema.nome}`"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 px-3 py-2"
                    >
                        <span class="min-w-0">
                            <Link
                                :href="`/sistemas/${d.sistema.id}`"
                                class="font-medium hover:text-primary"
                                >{{ d.sistema.nome }}</Link
                            >
                            <span
                                v-if="d.sistema.papeis.length"
                                class="ml-2 text-xs text-muted-foreground"
                                >{{ d.sistema.papeis.join(', ') }}</span
                            >
                        </span>
                        <label class="inline-flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                class="size-4 accent-primary"
                                :checked="!!d.contratacao?.ligado"
                                :disabled="!administrador || !c.ligado"
                                @change="
                                    ligarDentro(
                                        c,
                                        d,
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            />
                            {{ d.contratacao?.ligado ? 'Ligado' : 'Desligado' }}
                        </label>
                    </div>
                    <div
                        v-if="
                            d.contratacao &&
                            (d.contratacao.ligado ||
                                d.contratacao.situacao !== 'nao_ativada')
                        "
                        class="border-t border-border p-3"
                    >
                        <PainelDaContratacao
                            :key="`${d.contratacao.id}-${d.contratacao.situacao}-${d.contratacao.identificador}`"
                            :empresa-id="empresa.id"
                            :contratacao="d.contratacao"
                            :sistema="d.sistema"
                            :tipo="d.tipo"
                            :hospedeiro="hospedeiro(c)"
                            :pode-editar="administrador"
                        />
                    </div>
                </div>
            </div>
        </CardDeSecao>

        <p v-if="!sistemas.length" class="text-sm text-muted-foreground">
            A empresa ainda não tem nenhum sistema.
        </p>

        <form
            v-if="administrador && sistemasParaContratar.length"
            class="grid gap-3 rounded-lg border border-dashed border-border p-4 sm:grid-cols-[1fr_auto] sm:items-start"
            @submit.prevent="contratarSistema"
        >
            <Campo
                rotulo="Contratar sistema"
                para="contratar"
                :erro="contratar.errors.sistema_id"
            >
                <select
                    id="contratar"
                    v-model="contratar.sistema_id"
                    required
                    :class="classeDoSelect"
                >
                    <option :value="null" disabled>Escolha o sistema</option>
                    <option
                        v-for="s in sistemasParaContratar"
                        :key="s.id"
                        :value="s.id"
                    >
                        {{ s.nome }}
                    </option>
                </select>
            </Campo>
            <Button
                type="submit"
                class="sm:mt-5"
                :disabled="contratar.processing"
                ><Plus /> Contratar</Button
            >
        </form>
    </template>

    <CardDeSecao v-else-if="aba === 'dados'">
        <FormularioDaEmpresa
            :key="JSON.stringify(empresa)"
            :empresa="empresa"
            :grupos="grupos"
            :somente-leitura="!administrador"
        />
    </CardDeSecao>

    <CardDeSecao v-else titulo="O que foi feito nesta empresa" sem-padding>
        <table v-if="registros.length" :class="classeDaTabela">
            <tbody>
                <tr v-for="r in registros" :key="r.id">
                    <td class="tabular-nums">
                        {{ dataEHora(r.quando) }}
                    </td>
                    <td>{{ r.autor }}</td>
                    <td>{{ r.descricao }}</td>
                </tr>
            </tbody>
        </table>
        <p v-else class="px-5 py-4 text-sm text-muted-foreground">
            Nenhum registro.
        </p>
    </CardDeSecao>

    <BarraDeAcoes
        v-if="barra.temPartes.value"
        registro="empresa"
        :alterado="barra.alterado.value"
        :processando="barra.processando.value"
        enviar="clique"
        @salvar="barra.salvar"
        @descartar="barra.descartar"
    />
</template>
