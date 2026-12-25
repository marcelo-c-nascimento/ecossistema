<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Mail, ShieldOff, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirmar } from '@/lib/confirmar';
import { dataEHora } from '@/lib/estilos';

const props = defineProps<{
    usuario: {
        id: number;
        nome: string;
        email: string;
        ativo: boolean;
        papel: 'administrador' | 'suporte';
        doisFatores: boolean;
        ultimoAcesso: string | null;
        criadoEm: string;
    } | null;
    papeis: { valor: string; rotulo: string; descricao: string }[];
}>();

const pagina = usePage();
/** O erro da exclusão (a si mesmo, o último Administrador), vindo do servidor. */
const erroDaExclusao = computed(
    () => (pagina.props.errors as Record<string, string> | undefined)?.usuario,
);
const eu = computed(
    () => usePage().props.auth.usuario?.id === props.usuario?.id,
);

const form = useForm({
    nome: props.usuario?.nome ?? '',
    email: props.usuario?.email ?? '',
    papel: props.usuario?.papel ?? 'suporte',
    ativo: props.usuario?.ativo ?? true,
});

function salvar(): void {
    if (props.usuario) {
        form.put(`/usuarios/${props.usuario.id}`, {
            preserveScroll: true,
            onSuccess: () => form.defaults(),
        });
    } else {
        form.post('/usuarios');
    }
}

function descartar(): void {
    form.reset();
    form.clearErrors();
}

async function redefinirDoisFatores(): Promise<void> {
    const ok = await confirmar({
        titulo: 'Apagar a verificação em duas etapas?',
        descricao:
            'Use quando a pessoa perdeu o celular. No próximo acesso, ela configura de novo.',
        confirmar: 'Apagar',
        perigo: true,
    });

    if (ok && props.usuario) {
        router.delete(`/usuarios/${props.usuario.id}/dois-fatores`, {
            preserveScroll: true,
        });
    }
}

async function excluir(): Promise<void> {
    if (!props.usuario) {
        return;
    }

    const ok = await confirmar({
        titulo: `Excluir ${props.usuario.nome}?`,
        descricao:
            'A pessoa perde o acesso na hora e sai da lista de usuários. Os registros do que ela fez ficam, com o nome dela. Não dá para desfazer.',
        confirmar: 'Excluir',
        perigo: true,
    });

    if (ok) {
        router.delete(`/usuarios/${props.usuario.id}`, {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <Head :title="usuario ? usuario.nome : 'Novo usuário'" />
    <CabecalhoDaPagina
        sobretitulo="Usuários"
        :titulo="usuario ? usuario.nome : 'Novo usuário'"
        :descricao="
            usuario
                ? `Cadastrado em ${dataEHora(usuario.criadoEm)} · último acesso ${dataEHora(usuario.ultimoAcesso)}`
                : 'A pessoa recebe um e-mail para criar a senha e, no primeiro acesso, ativa a verificação em duas etapas.'
        "
    >
        <template v-if="usuario" #acoes>
            <Button
                variant="outline"
                @click="
                    router.post(
                        `/usuarios/${usuario.id}/convite`,
                        {},
                        { preserveScroll: true },
                    )
                "
                ><Mail /> Enviar link da senha</Button
            >
            <Button
                v-if="usuario.doisFatores && !eu"
                variant="outline"
                @click="redefinirDoisFatores"
                ><ShieldOff /> Apagar verificação em duas etapas</Button
            >
            <Button
                v-if="!eu"
                variant="destructive"
                data-test="excluir-usuario"
                @click="excluir"
                ><Trash2 /> Excluir</Button
            >
        </template>
    </CabecalhoDaPagina>
    <InputError v-if="usuario" :message="erroDaExclusao" class="mb-4" />
    <CardDeSecao>
        <form class="grid max-w-xl gap-4" @submit.prevent="salvar">
            <Campo rotulo="Nome" para="usuario-nome" :erro="form.errors.nome">
                <Input
                    id="usuario-nome"
                    v-model="form.nome"
                    required
                    maxlength="120"
                />
            </Campo>
            <Campo
                rotulo="E-mail"
                para="usuario-email"
                :erro="form.errors.email"
            >
                <Input
                    id="usuario-email"
                    v-model="form.email"
                    type="email"
                    required
                />
            </Campo>
            <fieldset class="grid gap-2">
                <legend class="mb-1 text-sm font-medium">Papel</legend>
                <label
                    v-for="p in papeis"
                    :key="p.valor"
                    class="flex items-start gap-3 rounded-md border border-border p-3"
                >
                    <input
                        v-model="form.papel"
                        type="radio"
                        :value="p.valor"
                        class="mt-1 accent-primary"
                    />
                    <span>
                        <span class="font-medium">{{ p.rotulo }}</span>
                        <span class="block text-xs text-muted-foreground">{{
                            p.descricao
                        }}</span>
                    </span>
                </label>
                <InputError :message="form.errors.papel" />
            </fieldset>
            <label
                v-if="usuario"
                class="inline-flex items-center gap-2 text-sm"
            >
                <input
                    v-model="form.ativo"
                    type="checkbox"
                    class="size-4 accent-primary"
                />
                Ativo (desmarque para tirar o acesso na hora)
            </label>
            <BarraDeAcoes
                registro="usuário"
                :criando="!usuario"
                :alterado="form.isDirty"
                :processando="form.processing"
                @descartar="descartar"
            />
        </form>
    </CardDeSecao>
</template>
