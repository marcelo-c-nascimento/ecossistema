<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';

defineProps<{ twoFactorEnabled: boolean; requiresConfirmation: boolean }>();

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

function salvarSenha(): void {
    form.put('/conta/senha', {
        preserveScroll: true,
        onFinish: () => form.reset(),
    });
}

function descartar(): void {
    form.reset();
    form.clearErrors();
}
</script>

<template>
    <Head title="Senha e verificação" />
    <CabecalhoDaPagina
        sobretitulo="Minha conta"
        titulo="Senha e verificação em duas etapas"
    >
        <template #acoes>
            <Button variant="outline" as-child
                ><Link href="/conta/perfil">Perfil</Link></Button
            >
        </template>
    </CabecalhoDaPagina>

    <div
        v-if="!twoFactorEnabled"
        class="rounded-lg border border-aviso bg-aviso-suave p-4 text-sm text-aviso"
    >
        Ative a verificação em duas etapas para usar o Ecossistema.
    </div>

    <CardDeSecao>
        <ManageTwoFactor
            can-manage-two-factor
            :requires-confirmation="requiresConfirmation"
            :two-factor-enabled="twoFactorEnabled"
        />
    </CardDeSecao>

    <CardDeSecao titulo="Trocar senha">
        <form class="grid max-w-lg gap-4" @submit.prevent="salvarSenha">
            <Campo
                rotulo="Senha atual"
                para="current_password"
                :erro="form.errors.current_password"
            >
                <PasswordInput
                    id="current_password"
                    v-model="form.current_password"
                    autocomplete="current-password"
                />
            </Campo>
            <Campo
                rotulo="Nova senha"
                para="password"
                :erro="form.errors.password"
            >
                <PasswordInput
                    id="password"
                    v-model="form.password"
                    autocomplete="new-password"
                />
            </Campo>
            <Campo rotulo="Repita a nova senha" para="password_confirmation">
                <PasswordInput
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    autocomplete="new-password"
                />
            </Campo>
            <BarraDeAcoes
                registro="senha"
                :alterado="form.isDirty"
                :processando="form.processing"
                @descartar="descartar"
            />
        </form>
    </CardDeSecao>
</template>
