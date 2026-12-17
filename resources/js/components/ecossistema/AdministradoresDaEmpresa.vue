<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { LoaderCircle, Pencil, Plus, RefreshCw } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import Campo from '@/components/base/Campo.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { classeDaTabela, dataEHora } from '@/lib/estilos';
import type { AdministradorDaEmpresa } from '@/types/ecossistema';

/**
 * Os administradores da empresa num sistema já ativado (lidos do sistema na hora): "Novo
 * administrador" cria mais um e o sistema manda o convite; "Trocar e-mail" troca o de um e
 * reenvia o convite (os outros não mudam).
 */
const props = defineProps<{
    empresaId: number;
    contratacaoId: number;
    sistemaNome: string;
    podeEditar: boolean;
}>();

const base = computed(
    () =>
        `/empresas/${props.empresaId}/sistemas/${props.contratacaoId}/administradores`,
);
const prefixo = computed(() => `administradores-${props.contratacaoId}`);
const administradores = ref<AdministradorDaEmpresa[]>([]);
const carregando = ref(false);
const erroAoCarregar = ref<string | null>(null);
const criando = ref(false);
const trocando = ref<number | null>(null);

const novo = useForm({ nome: '', email: '' });
const troca = useForm({ email: '' });

const rotulos: Record<AdministradorDaEmpresa['situacao'], string> = {
    convidado: 'Convidado',
    ativo: 'Ativo',
    inativo: 'Inativo',
};
const cores: Record<
    AdministradorDaEmpresa['situacao'],
    'soft' | 'success' | 'secondary'
> = {
    convidado: 'soft',
    ativo: 'success',
    inativo: 'secondary',
};

async function carregar(): Promise<void> {
    carregando.value = true;
    erroAoCarregar.value = null;

    try {
        const resposta = await fetch(base.value, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });
        const dados = (await resposta.json()) as {
            administradores?: AdministradorDaEmpresa[];
            mensagem?: string;
        };

        if (!resposta.ok) {
            erroAoCarregar.value =
                dados.mensagem ??
                `Não deu para ler os administradores (erro ${resposta.status}).`;

            return;
        }

        administradores.value = dados.administradores ?? [];
    } catch {
        erroAoCarregar.value = `${props.sistemaNome} não respondeu.`;
    } finally {
        carregando.value = false;
    }
}

onMounted(carregar);

function criar(): void {
    novo.post(base.value, {
        preserveScroll: true,
        onSuccess: () => {
            novo.reset();
            criando.value = false;
            carregar();
        },
    });
}

function abrirTroca(a: AdministradorDaEmpresa): void {
    trocando.value = a.id;
    troca.email = a.email;
    troca.clearErrors();
}

function trocarEmail(a: AdministradorDaEmpresa): void {
    troca.put(`${base.value}/${a.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            trocando.value = null;
            troca.reset();
            carregar();
        },
    });
}

function erroDaTroca(id: number): string | undefined {
    const erros = troca.errors as Record<string, string | undefined>;

    return erros.email ?? erros[`email_${id}`];
}
</script>

<template>
    <div class="space-y-3" :data-test="prefixo">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm font-medium">
                Administradores da empresa em {{ sistemaNome }}
            </p>
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    size="sm"
                    variant="ghost"
                    :disabled="carregando"
                    @click="carregar"
                    ><RefreshCw /> Atualizar</Button
                >
                <Button
                    v-if="podeEditar && !criando"
                    size="sm"
                    variant="outline"
                    data-test="novo-administrador"
                    @click="criando = true"
                    ><Plus /> Novo administrador</Button
                >
            </div>
        </div>

        <form
            v-if="criando"
            class="grid gap-3 rounded-md border border-border p-3 sm:grid-cols-[1fr_1fr_auto] sm:items-start"
            @submit.prevent="criar"
        >
            <Campo
                rotulo="Nome"
                :para="`${prefixo}-nome`"
                :erro="novo.errors.nome"
            >
                <Input
                    :id="`${prefixo}-nome`"
                    v-model="novo.nome"
                    required
                    maxlength="120"
                />
            </Campo>
            <Campo
                rotulo="E-mail"
                :para="`${prefixo}-email`"
                :erro="novo.errors.email"
                ajuda="Recebe o convite para criar a senha."
            >
                <Input
                    :id="`${prefixo}-email`"
                    v-model="novo.email"
                    type="email"
                    required
                    maxlength="255"
                />
            </Campo>
            <div class="flex flex-wrap gap-2 sm:mt-5">
                <Button type="submit" :disabled="novo.processing"
                    >Criar e convidar</Button
                >
                <Button
                    type="button"
                    variant="ghost"
                    @click="
                        criando = false;
                        novo.reset();
                        novo.clearErrors();
                    "
                    >Cancelar</Button
                >
            </div>
        </form>

        <p
            v-if="carregando && !administradores.length"
            class="flex items-center gap-2 text-sm text-muted-foreground"
        >
            <LoaderCircle class="size-4 animate-spin" /> Lendo de
            {{ sistemaNome }}…
        </p>
        <InputError :message="erroAoCarregar ?? undefined" />

        <div
            v-if="administradores.length"
            class="rounded-md border border-border"
        >
            <table :class="classeDaTabela">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>E-mail</th>
                        <th>Situação</th>
                        <th>Último acesso</th>
                        <th v-if="podeEditar">
                            <span class="sr-only">Ações</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="a in administradores"
                        :key="a.id"
                        :data-test="`administrador-${a.id}`"
                    >
                        <td class="font-medium">{{ a.nome }}</td>
                        <td>
                            <form
                                v-if="trocando === a.id"
                                class="grid gap-2"
                                @submit.prevent="trocarEmail(a)"
                            >
                                <Input
                                    v-model="troca.email"
                                    type="email"
                                    required
                                    maxlength="255"
                                    :aria-label="`Novo e-mail de ${a.nome}`"
                                />
                                <InputError :message="erroDaTroca(a.id)" />
                                <div class="flex flex-wrap gap-2">
                                    <Button
                                        type="submit"
                                        size="sm"
                                        :disabled="troca.processing"
                                        >Trocar e reenviar o convite</Button
                                    >
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        @click="trocando = null"
                                        >Cancelar</Button
                                    >
                                </div>
                            </form>
                            <template v-else>{{ a.email }}</template>
                        </td>
                        <td>
                            <Badge :variant="cores[a.situacao]">{{
                                rotulos[a.situacao]
                            }}</Badge>
                        </td>
                        <td class="tabular-nums">
                            {{ dataEHora(a.ultimo_acesso_em) }}
                        </td>
                        <td v-if="podeEditar">
                            <Button
                                v-if="trocando !== a.id"
                                size="sm"
                                variant="ghost"
                                class="h-auto max-w-full whitespace-normal"
                                :data-test="`trocar-email-${a.id}`"
                                @click="abrirTroca(a)"
                                ><Pencil /> Trocar e-mail</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            v-else-if="!carregando && !erroAoCarregar"
            class="text-sm text-muted-foreground"
        >
            Nenhum administrador em {{ sistemaNome }}.
        </p>
    </div>
</template>
