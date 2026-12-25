<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import Campo from '@/components/base/Campo.vue';
import CampoFormatado from '@/components/base/CampoFormatado.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * Empresas › a empresa › Sistemas › Painel do Conectus › Dados: o que é só do Conectus (fuso,
 * cores, logo, limite de números de WhatsApp e o contato da empresa para o Suporte). O nome, a
 * situação, os módulos e os serviços são da ficha da empresa no Ecossistema.
 */
type DadosDaEmpresa = {
    nome: string;
    slug: string;
    fuso: string;
    cor_primaria: string;
    cor_secundaria: string;
    ativa: boolean;
    limite_de_numeros: number;
    suporte_email: string | null;
    suporte_celular: string | null;
    logo: string | null;
    gerida_pelo_ecossistema: boolean;
    demonstracao: boolean;
    servicos: Record<string, boolean>;
};

const props = defineProps<{
    painel: string;
    podeEditar: boolean;
    dados: { empresa: DadosDaEmpresa };
}>();

const empresa = props.dados.empresa;

const form = useForm<{
    fuso: string;
    cor_primaria: string;
    cor_secundaria: string;
    limite_de_numeros: number;
    suporte_email: string;
    suporte_celular: string;
    logo: File | null;
    remover_logo: boolean;
}>({
    fuso: empresa.fuso,
    cor_primaria: empresa.cor_primaria,
    cor_secundaria: empresa.cor_secundaria,
    limite_de_numeros: empresa.limite_de_numeros,
    suporte_email: empresa.suporte_email ?? '',
    suporte_celular: empresa.suporte_celular ?? '',
    logo: null,
    remover_logo: false,
});

function salvar(): void {
    form.post(`${props.painel}/dados`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset('logo', 'remover_logo');
            form.defaults();
            limparCampoDoLogo();
        },
    });
}

const campoDoLogo = ref<HTMLInputElement | null>(null);

function limparCampoDoLogo(): void {
    if (campoDoLogo.value) {
        campoDoLogo.value.value = '';
    }
}

function descartar(): void {
    form.reset();
    form.clearErrors();
    limparCampoDoLogo();
}
</script>

<template>
    <CardDeSecao
        titulo="Dados e identidade visual"
        descricao="As cores e o logo aparecem nas telas do Conectus embutidas no sistema e no formulário público. O nome e a situação são da ficha da empresa (aba Dados)."
    >
        <p
            class="mb-4 text-sm text-muted-foreground"
            data-test="resumo-no-conectus"
        >
            Identificador no Conectus: <code>{{ empresa.slug }}</code> ·
            {{ empresa.ativa ? 'ativa' : 'suspensa' }}
            <template v-if="empresa.gerida_pelo_ecossistema">
                · gerida pelo Ecossistema</template
            >
            · Suporte:
            {{ empresa.servicos.suporte ? 'ligado' : 'desligado' }} · Enfeites:
            {{ empresa.servicos.enfeites ? 'ligados' : 'desligados' }}
            <template v-if="empresa.demonstracao">
                · Demonstração (dados fictícios; nada é enviado)</template
            >
        </p>
        <form class="grid gap-4 md:grid-cols-2" @submit.prevent="salvar">
            <fieldset :disabled="!podeEditar" class="contents">
                <Campo
                    rotulo="Fuso horário"
                    para="fuso"
                    :erro="form.errors.fuso"
                >
                    <Input id="fuso" v-model="form.fuso" required />
                </Campo>
                <Campo
                    rotulo="Limite de números de WhatsApp"
                    para="limite_de_numeros"
                    :erro="form.errors.limite_de_numeros"
                    ajuda="Quantos números a empresa pode ter, contando os que ela mesma adiciona em Configurações › Números de WhatsApp."
                >
                    <Input
                        id="limite_de_numeros"
                        v-model.number="form.limite_de_numeros"
                        type="number"
                        min="1"
                        max="50"
                        required
                        data-test="limite-de-numeros"
                    />
                </Campo>
                <Campo
                    rotulo="Cor principal"
                    para="cor_primaria"
                    :erro="form.errors.cor_primaria"
                >
                    <div class="flex gap-2">
                        <input
                            v-model="form.cor_primaria"
                            type="color"
                            class="h-9 w-12 shrink-0 rounded-md border border-input"
                            aria-label="Escolher cor principal"
                        />
                        <Input
                            id="cor_primaria"
                            v-model="form.cor_primaria"
                            class="font-mono"
                        />
                    </div>
                </Campo>
                <Campo
                    rotulo="Cor de destaque"
                    para="cor_secundaria"
                    :erro="form.errors.cor_secundaria"
                >
                    <div class="flex gap-2">
                        <input
                            v-model="form.cor_secundaria"
                            type="color"
                            class="h-9 w-12 shrink-0 rounded-md border border-input"
                            aria-label="Escolher cor de destaque"
                        />
                        <Input
                            id="cor_secundaria"
                            v-model="form.cor_secundaria"
                            class="font-mono"
                        />
                    </div>
                </Campo>
                <Campo
                    rotulo="Logo (PNG, JPG, WEBP ou SVG, até 1 MB)"
                    para="logo"
                    :erro="form.errors.logo"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <img
                            v-if="empresa.logo && !form.remover_logo"
                            :src="empresa.logo"
                            alt=""
                            class="h-10 max-w-[120px] object-contain"
                        />
                        <input
                            id="logo"
                            ref="campoDoLogo"
                            type="file"
                            accept="image/*"
                            class="min-w-0 text-sm"
                            @change="
                                form.logo =
                                    ($event.target as HTMLInputElement)
                                        .files?.[0] ?? null
                            "
                        />
                    </div>
                    <Label
                        v-if="empresa.logo"
                        class="mt-1 flex items-center gap-2 text-xs font-normal"
                    >
                        <Checkbox v-model="form.remover_logo" /> Remover logo
                    </Label>
                </Campo>
                <Campo
                    rotulo="E-mail de suporte da empresa"
                    para="suporte_email"
                    :erro="form.errors.suporte_email"
                    ajuda="Suporte: recebe os avisos dos chamados quando quem abriu não tem e-mail no cadastro."
                >
                    <Input
                        id="suporte_email"
                        v-model="form.suporte_email"
                        type="email"
                        data-test="empresa-suporte-email"
                    />
                </Campo>
                <Campo
                    rotulo="Celular de suporte da empresa"
                    para="suporte_celular"
                    :erro="form.errors.suporte_celular"
                    ajuda="Suporte: recebe o aviso pelo WhatsApp quando quem abriu não tem celular no cadastro."
                >
                    <CampoFormatado
                        id="suporte_celular"
                        v-model="form.suporte_celular"
                        tipo="telefone"
                        data-test="empresa-suporte-celular"
                    />
                </Campo>
            </fieldset>
            <div v-if="podeEditar" class="md:col-span-2">
                <BarraDeAcoes
                    registro="dados da empresa no Conectus"
                    :alterado="form.isDirty"
                    :processando="form.processing"
                    @descartar="descartar"
                />
            </div>
        </form>
    </CardDeSecao>
</template>
