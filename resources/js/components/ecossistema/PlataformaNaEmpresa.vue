<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowDownToLine,
    ArrowUpFromLine,
    History,
    Plug,
    Plus,
    RefreshCw,
    SearchCheck,
    Star,
    Trash2,
} from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import Campo from '@/components/base/Campo.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirmar } from '@/lib/confirmar';
import { classeDaTabela, dataEHora } from '@/lib/estilos';

/**
 * O que era da Plataforma do sistema, por empresa (Etapa 3): os domínios, o resumo da empresa no
 * sistema, o grupo dos dois lados e a conexão com o subsistema ligado dentro. Lido do sistema
 * depois de a tela abrir (a tela da empresa não espera o sistema); some quando o sistema não
 * informa nada disso.
 */

type Dominio = {
    id: number;
    dominio: string;
    principal: boolean;
    visto_em: string | null;
    coolify: 'aguardando_deploy' | 'aplicado' | 'manual' | null;
    automatico: boolean;
    passo_manual: string | null;
};

type Painel = {
    disponivel: boolean;
    sistema?: string;
    identificador?: string;
    erro?: string | null;
    dominios?: {
        dominios: Dominio[];
        coolify: {
            configurado: boolean;
            deploy_pendente_desde: string | null;
            host_da_plataforma: string | null;
        };
        dominio_das_clinicas: string | null;
        clinica: {
            banco?: string;
            rotulo_da_situacao?: string;
            erro_da_criacao?: string | null;
            ultimo_acesso_em?: string | null;
            espaco_do_banco?: number | null;
            espaco_dos_arquivos?: number | null;
            espaco_medido_em?: string | null;
            ultimo_backup_em?: string | null;
            ultimo_backup_ok?: boolean | null;
            ultimo_backup_erro?: string | null;
        };
    } | null;
    grupo?: {
        noSistema: {
            nome: string | null;
            outras: string[];
            usuarios: number;
        };
        noEcossistema: string | null;
    } | null;
    conexoes?: { id: number; nome: string }[];
};

const props = defineProps<{
    empresaId: number;
    contratacaoId: number;
    sistemaId: number;
    podeEditar: boolean;
}>();

const pagina = usePage();
const painel = ref<Painel | null>(null);
const carregando = ref(false);
const falhaAoLer = ref<string | null>(null);
const base = computed(
    () => `/empresas/${props.empresaId}/sistemas/${props.contratacaoId}`,
);
const erros = computed(
    () => (pagina.props.errors ?? {}) as Record<string, string | undefined>,
);
const novo = useForm({ dominio: '', principal: false });
const ocupado = ref(false);

async function carregar(): Promise<void> {
    carregando.value = true;

    try {
        const resposta = await fetch(`${base.value}/plataforma`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (!resposta.ok) {
            throw new Error(String(resposta.status));
        }

        painel.value = (await resposta.json()) as Painel;
        falhaAoLer.value = null;
    } catch {
        falhaAoLer.value =
            'Não deu para ler o que o sistema tem desta empresa agora.';
    } finally {
        carregando.value = false;
    }
}

onMounted(carregar);

/** Um pedido ao Ecossistema (que pede ao sistema); depois, relê o painel. */
function pedir(
    metodo: 'post' | 'put' | 'delete',
    caminho: string,
    dados: Record<string, string> = {},
): void {
    ocupado.value = true;
    router.visit(`${base.value}/${caminho}`, {
        method: metodo,
        data: dados,
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            ocupado.value = false;
            carregar();
        },
    });
}

function adicionar(): void {
    novo.post(`${base.value}/dominios`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => novo.reset(),
        onFinish: () => carregar(),
    });
}

async function remover(d: Dominio): Promise<void> {
    const ok = await confirmar({
        titulo: `Remover ${d.dominio}?`,
        descricao:
            'O domínio deixa de abrir a empresa e sai da lista do Coolify (ou o sistema mostra o passo para fazer à mão).',
        confirmar: 'Remover',
        perigo: true,
    });

    if (ok) {
        pedir('delete', `dominios/${d.id}`);
    }
}

async function levarGrupo(): Promise<void> {
    const grupo = painel.value?.grupo;

    if (!grupo) {
        return;
    }

    const ok = await confirmar({
        titulo: grupo.noEcossistema
            ? `Levar o grupo ${grupo.noEcossistema} a ${painel.value?.sistema}?`
            : `Tirar a empresa do grupo em ${painel.value?.sistema}?`,
        descricao: grupo.noEcossistema
            ? 'A empresa entra no grupo de mesmo nome (ou num novo) e o índice dos usuários é montado.'
            : 'No Ecossistema a empresa não tem grupo. Lá, ela sai do grupo e o índice dos usuários dela é apagado (os usuários continuam).',
        confirmar: grupo.noEcossistema ? 'Levar' : 'Tirar do grupo',
        perigo: !grupo.noEcossistema,
    });

    if (ok) {
        pedir('put', 'grupo');
    }
}

const grupoIgual = computed(() => {
    const g = painel.value?.grupo;

    if (!g) {
        return true;
    }

    const normal = (nome: string | null) =>
        (nome ?? '').trim().replace(/\s+/g, ' ').toLocaleLowerCase('pt-BR');

    return normal(g.noEcossistema) === normal(g.noSistema.nome);
});

function tamanho(bytes: number | null | undefined): string {
    if (bytes === null || bytes === undefined) {
        return '—';
    }

    const unidades = ['B', 'KB', 'MB', 'GB', 'TB'];
    let valor = bytes;
    let i = 0;

    while (valor >= 1024 && i < unidades.length - 1) {
        valor /= 1024;
        i++;
    }

    return `${valor.toLocaleString('pt-BR', { maximumFractionDigits: i === 0 ? 0 : 1 })} ${unidades[i]}`;
}

const rotuloDoCoolify: Record<string, string> = {
    aguardando_deploy: 'Aguardando o deploy',
    aplicado: 'No Coolify',
    manual: 'Passo manual',
};
</script>

<template>
    <div
        v-if="falhaAoLer || (painel && painel.disponivel)"
        class="mt-6 space-y-6 border-t border-border pt-4"
        data-test="plataforma-na-empresa"
    >
        <p v-if="falhaAoLer" class="text-sm text-destructive">
            {{ falhaAoLer }}
            <Button size="sm" variant="ghost" @click="carregar"
                ><RefreshCw /> Ler de novo</Button
            >
        </p>

        <template v-if="painel?.disponivel">
            <p
                v-if="painel.erro"
                class="rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm break-words"
            >
                {{ painel.erro }}
            </p>

            <!-- Domínios -->
            <section
                v-if="painel.dominios"
                class="min-w-0 space-y-3"
                data-test="dominios"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-sm font-medium">
                        Domínios em {{ painel.sistema }}
                    </p>
                    <Link
                        :href="`/registros/sistemas/${sistemaId}?empresa=${painel.identificador}`"
                        class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-primary"
                        ><History class="size-4" /> Registros desta empresa em
                        {{ painel.sistema }}</Link
                    >
                </div>
                <p
                    v-if="painel.dominios.coolify.deploy_pendente_desde"
                    class="rounded-md border border-aviso/30 bg-aviso-suave p-3 text-sm"
                >
                    Há domínio novo aguardando o deploy desde
                    {{
                        dataEHora(
                            painel.dominios.coolify.deploy_pendente_desde,
                        )
                    }}. Use <strong>Aplicar no Coolify</strong> em
                    <Link
                        :href="`/sistemas/${sistemaId}`"
                        class="underline hover:text-primary"
                        >Sistemas › {{ painel.sistema }}</Link
                    >.
                </p>
                <InputError :message="erros.dominios" />
                <table :class="classeDaTabela">
                    <thead>
                        <tr>
                            <th>Domínio</th>
                            <th>Situação</th>
                            <th>Visto em</th>
                            <th v-if="podeEditar" class="w-px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="d in painel.dominios.dominios"
                            :key="d.id"
                            :data-test="`dominio-${d.dominio}`"
                        >
                            <td class="min-w-0 break-all">
                                <a
                                    :href="`https://${d.dominio}`"
                                    target="_blank"
                                    rel="noopener"
                                    class="font-medium hover:text-primary"
                                    >{{ d.dominio }}</a
                                >
                                <span
                                    v-if="d.passo_manual"
                                    class="block text-xs break-words text-muted-foreground"
                                    >{{ d.passo_manual }}</span
                                >
                            </td>
                            <td>
                                <span class="flex flex-wrap gap-1">
                                    <Badge v-if="d.principal" variant="success"
                                        >Principal</Badge
                                    >
                                    <Badge v-if="d.automatico" variant="neutral"
                                        >Automático</Badge
                                    >
                                    <Badge
                                        v-if="d.coolify"
                                        :variant="
                                            d.coolify === 'aplicado'
                                                ? 'soft'
                                                : 'warning'
                                        "
                                        >{{ rotuloDoCoolify[d.coolify] }}</Badge
                                    >
                                </span>
                            </td>
                            <td class="tabular-nums">
                                {{ d.visto_em ? dataEHora(d.visto_em) : '—' }}
                            </td>
                            <td v-if="podeEditar" class="">
                                <span class="flex justify-end gap-1">
                                    <Button
                                        size="icon-sm"
                                        variant="ghost"
                                        :aria-label="`Conferir o DNS de ${d.dominio}`"
                                        title="Conferir o DNS"
                                        :disabled="ocupado"
                                        @click="
                                            pedir(
                                                'post',
                                                `dominios/${d.id}/conferir`,
                                            )
                                        "
                                        ><SearchCheck
                                    /></Button>
                                    <Button
                                        v-if="!d.principal"
                                        size="icon-sm"
                                        variant="ghost"
                                        :aria-label="`Tornar ${d.dominio} o principal`"
                                        title="Tornar principal"
                                        :disabled="ocupado"
                                        @click="
                                            pedir(
                                                'post',
                                                `dominios/${d.id}/principal`,
                                            )
                                        "
                                        ><Star
                                    /></Button>
                                    <Button
                                        v-if="!d.principal"
                                        size="icon-sm"
                                        variant="ghost"
                                        :aria-label="`Remover ${d.dominio}`"
                                        title="Remover"
                                        :disabled="ocupado"
                                        @click="remover(d)"
                                        ><Trash2
                                    /></Button>
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!painel.dominios.dominios.length">
                            <td
                                :colspan="podeEditar ? 4 : 3"
                                class="text-muted-foreground"
                            >
                                Nenhum domínio.
                            </td>
                        </tr>
                    </tbody>
                </table>
                <form
                    v-if="podeEditar"
                    class="grid gap-3 sm:grid-cols-[1fr_auto_auto] sm:items-start"
                    @submit.prevent="adicionar"
                >
                    <Campo
                        rotulo="Adicionar domínio"
                        para="novo-dominio"
                        :erro="novo.errors.dominio ?? erros.dominio"
                        :ajuda="`Só o domínio, como portal.empresa.com.br. O DNS dele aponta para ${painel.dominios.coolify.host_da_plataforma ?? 'o endereço da plataforma'}.`"
                    >
                        <Input
                            id="novo-dominio"
                            v-model="novo.dominio"
                            required
                            maxlength="253"
                            autocomplete="off"
                        />
                    </Campo>
                    <label
                        class="inline-flex items-center gap-2 text-sm sm:mt-8"
                    >
                        <input
                            v-model="novo.principal"
                            type="checkbox"
                            class="size-4 accent-primary"
                        />
                        Principal
                    </label>
                    <Button
                        type="submit"
                        class="sm:mt-6"
                        :disabled="novo.processing"
                        ><Plus /> Adicionar</Button
                    >
                </form>
            </section>

            <!-- O resumo da empresa no sistema -->
            <dl
                v-if="painel.dominios?.clinica"
                class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2"
                data-test="resumo-no-sistema"
            >
                <div class="min-w-0">
                    <dt class="text-muted-foreground">Situação lá</dt>
                    <dd class="break-words">
                        {{ painel.dominios.clinica.rotulo_da_situacao ?? '—' }}
                        <span
                            v-if="painel.dominios.clinica.erro_da_criacao"
                            class="block text-xs text-destructive"
                            >{{ painel.dominios.clinica.erro_da_criacao }}</span
                        >
                    </dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-muted-foreground">Banco</dt>
                    <dd class="font-mono text-xs break-all">
                        {{ painel.dominios.clinica.banco ?? '—' }}
                    </dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-muted-foreground">Último acesso</dt>
                    <dd>
                        {{
                            painel.dominios.clinica.ultimo_acesso_em
                                ? dataEHora(
                                      painel.dominios.clinica.ultimo_acesso_em,
                                  )
                                : 'Ninguém entrou ainda'
                        }}
                    </dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-muted-foreground">Espaço</dt>
                    <dd v-if="painel.dominios.clinica.espaco_medido_em">
                        {{ tamanho(painel.dominios.clinica.espaco_do_banco) }}
                        no banco ·
                        {{
                            tamanho(painel.dominios.clinica.espaco_dos_arquivos)
                        }}
                        em arquivos (medido em
                        {{
                            dataEHora(painel.dominios.clinica.espaco_medido_em)
                        }})
                    </dd>
                    <dd v-else>Ainda não medido</dd>
                </div>
                <div class="min-w-0 sm:col-span-2">
                    <dt class="text-muted-foreground">Último backup</dt>
                    <dd
                        v-if="painel.dominios.clinica.ultimo_backup_em"
                        class="break-words"
                    >
                        {{
                            dataEHora(painel.dominios.clinica.ultimo_backup_em)
                        }}
                        ·
                        <span
                            :class="
                                painel.dominios.clinica.ultimo_backup_ok
                                    ? 'text-money-income'
                                    : 'text-destructive'
                            "
                            >{{
                                painel.dominios.clinica.ultimo_backup_ok
                                    ? 'concluído'
                                    : `falhou: ${painel.dominios.clinica.ultimo_backup_erro ?? 'sem detalhe'}`
                            }}</span
                        >
                    </dd>
                    <dd v-else>Nenhum ainda</dd>
                </div>
            </dl>

            <!-- Grupo -->
            <section
                v-if="painel.grupo"
                class="min-w-0 space-y-2"
                data-test="grupo-no-sistema"
            >
                <p class="text-sm font-medium">Grupo</p>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    <div class="min-w-0">
                        <dt class="text-muted-foreground">No Ecossistema</dt>
                        <dd class="break-words">
                            {{ painel.grupo.noEcossistema ?? 'Sem grupo' }}
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-muted-foreground">
                            Em {{ painel.sistema }}
                        </dt>
                        <dd class="break-words">
                            {{ painel.grupo.noSistema.nome ?? 'Sem grupo' }}
                            <span
                                v-if="painel.grupo.noSistema.nome"
                                class="block text-xs text-muted-foreground"
                                >{{
                                    painel.grupo.noSistema.usuarios
                                }}
                                usuário(s) no índice do grupo{{
                                    painel.grupo.noSistema.outras.length
                                        ? ` · com ${painel.grupo.noSistema.outras.join(', ')}`
                                        : ''
                                }}</span
                            >
                        </dd>
                    </div>
                </dl>
                <InputError :message="erros.grupo" />
                <p v-if="grupoIgual" class="text-xs text-muted-foreground">
                    Os dois lados estão iguais. Para mudar, troque o grupo em
                    Dados e leve-o a {{ painel.sistema }}.
                </p>
                <div
                    v-else-if="podeEditar"
                    class="flex flex-wrap gap-2"
                    data-test="acoes-do-grupo"
                >
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="ocupado"
                        @click="levarGrupo"
                        ><ArrowUpFromLine />
                        {{
                            painel.grupo.noEcossistema
                                ? `Levar o grupo do Ecossistema a ${painel.sistema}`
                                : `Tirar do grupo em ${painel.sistema}`
                        }}</Button
                    >
                    <Button
                        v-if="painel.grupo.noSistema.nome"
                        size="sm"
                        variant="outline"
                        :disabled="ocupado"
                        @click="pedir('post', 'grupo/trazer')"
                        ><ArrowDownToLine /> Trazer o grupo de
                        {{ painel.sistema }}</Button
                    >
                </div>
            </section>

            <!-- Conexões dos subsistemas ligados dentro -->
            <section
                v-for="c in painel.conexoes ?? []"
                :key="c.id"
                class="min-w-0 space-y-2"
                :data-test="`conexao-${c.nome}`"
            >
                <p class="text-sm font-medium">Conexão com {{ c.nome }}</p>
                <InputError :message="erros.conexao" />
                <div v-if="podeEditar" class="flex flex-wrap gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="ocupado"
                        @click="pedir('post', `conexoes/${c.id}/testar`)"
                        ><Plug /> Testar a conexão</Button
                    >
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="ocupado"
                        @click="pedir('post', `conexoes/${c.id}/sincronizar`)"
                        ><RefreshCw /> Sincronizar agora</Button
                    >
                </div>
            </section>

            <p v-if="carregando" class="text-xs text-muted-foreground">
                Lendo de {{ painel.sistema }}…
            </p>
        </template>
    </div>
</template>
