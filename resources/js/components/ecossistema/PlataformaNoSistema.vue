<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { History, MessageCircleQuestion, Rocket } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import { Button } from '@/components/ui/button';
import { confirmar } from '@/lib/confirmar';
import { dataEHora } from '@/lib/estilos';

/**
 * O que era da Plataforma do sistema e vale para ele todo (Etapa 3): o Coolify (o deploy que faz
 * o servidor responder pelos domínios novos), as perguntas ao assistente e os registros. Cada
 * parte só aparece quando o sistema informa que a tem (`estado.caracteristicas`).
 */

type Coolify = {
    disponivel: boolean;
    erro?: string | null;
    configurado?: boolean;
    deploy_pendente_desde?: string | null;
    host_da_plataforma?: string | null;
    aguardando_deploy?: number;
    manuais?: number;
};

const props = defineProps<{
    sistema: { id: number; nome: string };
    caracteristicas: Record<string, unknown>;
    podeEditar: boolean;
}>();

const tem = (chave: string) => props.caracteristicas[chave] === true;
const algum = computed(
    () => tem('coolify') || tem('assistente') || tem('registros'),
);
const coolify = ref<Coolify | null>(null);
const aplicando = ref(false);

async function lerCoolify(): Promise<void> {
    try {
        const resposta = await fetch(`/sistemas/${props.sistema.id}/coolify`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });
        coolify.value = resposta.ok
            ? ((await resposta.json()) as Coolify)
            : {
                  disponivel: true,
                  erro: 'Não deu para ler o Coolify agora.',
              };
    } catch {
        coolify.value = {
            disponivel: true,
            erro: 'Não deu para ler o Coolify agora.',
        };
    }
}

onMounted(() => {
    if (tem('coolify')) {
        lerCoolify();
    }
});

async function aplicar(): Promise<void> {
    const ok = await confirmar({
        titulo: `Aplicar no Coolify?`,
        descricao: `O Coolify faz o deploy de ${props.sistema.nome}: o servidor passa a responder pelos domínios novos e pede os certificados. O portal de todas as empresas reinicia (sem queda, com o health check).`,
        confirmar: 'Aplicar',
    });

    if (!ok) {
        return;
    }

    aplicando.value = true;
    router.post(
        `/sistemas/${props.sistema.id}/coolify/aplicar`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                aplicando.value = false;
                lerCoolify();
            },
        },
    );
}
</script>

<template>
    <CardDeSecao
        v-if="algum"
        titulo="Plataforma"
        :descricao="`O que vale para todas as empresas em ${sistema.nome} (antes, na tela da plataforma dele).`"
        data-test="plataforma-no-sistema"
    >
        <div class="space-y-5">
            <section v-if="tem('coolify')" class="min-w-0 space-y-2">
                <p class="text-sm font-medium">Coolify</p>
                <p v-if="!coolify" class="text-sm text-muted-foreground">
                    Lendo…
                </p>
                <p
                    v-else-if="coolify.erro"
                    class="text-sm break-words text-destructive"
                >
                    {{ coolify.erro }}
                </p>
                <template v-else>
                    <p class="text-sm break-words">
                        <template v-if="coolify.configurado">
                            A API do Coolify está configurada em
                            {{ sistema.nome }}: o domínio novo entra sozinho na
                            lista do Coolify e espera o deploy.
                        </template>
                        <template v-else>
                            A API do Coolify não está configurada em
                            {{ sistema.nome }}: cada domínio novo mostra o passo
                            para fazer à mão no Coolify.
                        </template>
                        <span
                            v-if="coolify.host_da_plataforma"
                            class="block text-xs text-muted-foreground"
                            >Os domínios apontam (CNAME) para
                            {{ coolify.host_da_plataforma }}.</span
                        >
                    </p>
                    <p
                        v-if="coolify.deploy_pendente_desde"
                        class="rounded-md border border-aviso/30 bg-aviso-suave p-3 text-sm"
                        data-test="deploy-pendente"
                    >
                        {{ coolify.aguardando_deploy }} domínio(s) aguardando o
                        deploy desde
                        {{ dataEHora(coolify.deploy_pendente_desde) }}.
                    </p>
                    <p
                        v-if="coolify.manuais"
                        class="text-xs text-muted-foreground"
                    >
                        {{ coolify.manuais }} domínio(s) com o passo manual
                        (veja em cada empresa › Sistemas).
                    </p>
                    <Button
                        v-if="podeEditar && coolify.configurado"
                        size="sm"
                        :variant="
                            coolify.deploy_pendente_desde
                                ? 'default'
                                : 'outline'
                        "
                        :disabled="aplicando"
                        data-test="aplicar-no-coolify"
                        @click="aplicar"
                        ><Rocket /> Aplicar no Coolify</Button
                    >
                </template>
            </section>

            <div class="flex flex-wrap gap-2">
                <Button v-if="tem('assistente')" as-child variant="outline">
                    <Link :href="`/sistemas/${sistema.id}/assistente`"
                        ><MessageCircleQuestion /> Perguntas ao assistente</Link
                    >
                </Button>
                <Button v-if="tem('registros')" as-child variant="outline">
                    <Link :href="`/registros/sistemas/${sistema.id}`"
                        ><History /> Registros de {{ sistema.nome }}</Link
                    >
                </Button>
            </div>
        </div>
    </CardDeSecao>
</template>
