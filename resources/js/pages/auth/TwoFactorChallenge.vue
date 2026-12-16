<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { store } from '@/routes/two-factor/login';

const usarCodigoDeRecuperacao = ref(false);
const codigo = ref('');

const textos = computed(() =>
    usarCodigoDeRecuperacao.value
        ? {
              titulo: 'Código de recuperação',
              descricao:
                  'Digite um dos códigos de recuperação que você guardou ao ativar a verificação.',
              alternar: 'usar o código do aplicativo',
          }
        : {
              titulo: 'Verificação em duas etapas',
              descricao:
                  'Digite o código de 6 dígitos do seu aplicativo autenticador.',
              alternar: 'usar um código de recuperação',
          },
);

watchEffect(() => {
    setLayoutProps({
        title: textos.value.titulo,
        description: textos.value.descricao,
    });
});

const alternar = (limparErros: () => void): void => {
    usarCodigoDeRecuperacao.value = !usarCodigoDeRecuperacao.value;
    limparErros();
    codigo.value = '';
};
</script>

<template>
    <Head title="Verificação em duas etapas" />

    <div class="space-y-6">
        <Form
            v-if="!usarCodigoDeRecuperacao"
            v-bind="store.form()"
            class="space-y-4"
            reset-on-error
            @error="codigo = ''"
            #default="{ errors, processing, clearErrors }"
        >
            <input type="hidden" name="code" :value="codigo" />
            <div class="flex flex-col items-center gap-3 text-center">
                <InputOTP
                    id="otp"
                    v-model="codigo"
                    :maxlength="6"
                    :disabled="processing"
                    autofocus
                >
                    <InputOTPGroup>
                        <InputOTPSlot
                            v-for="indice in 6"
                            :key="indice"
                            :index="indice - 1"
                        />
                    </InputOTPGroup>
                </InputOTP>
                <InputError :message="errors.code" />
            </div>
            <Button type="submit" class="w-full" :disabled="processing">
                Continuar
            </Button>
            <p class="text-center text-sm text-muted-foreground">
                ou
                <button
                    type="button"
                    class="text-foreground underline underline-offset-4"
                    @click="alternar(clearErrors)"
                >
                    {{ textos.alternar }}
                </button>
            </p>
        </Form>

        <Form
            v-else
            v-bind="store.form()"
            class="space-y-4"
            reset-on-error
            #default="{ errors, processing, clearErrors }"
        >
            <Input
                name="recovery_code"
                type="text"
                placeholder="Código de recuperação"
                v-focus
                required
            />
            <InputError :message="errors.recovery_code" />
            <Button type="submit" class="w-full" :disabled="processing">
                Continuar
            </Button>
            <p class="text-center text-sm text-muted-foreground">
                ou
                <button
                    type="button"
                    class="text-foreground underline underline-offset-4"
                    @click="alternar(clearErrors)"
                >
                    {{ textos.alternar }}
                </button>
            </p>
        </Form>
    </div>
</template>
