<script setup lang="ts">
import { confirmar, mostrarParaCopiar } from '@/lib/confirmar';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Copy, KeyRound, ShieldOff } from '@lucide/vue';
import { computed } from 'vue';
import { toast } from 'vue-sonner';
import BarraDeAcoes from '@/components/BarraDeAcoes.vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { classeDaTabela, classeDoCampo, dataEHora } from '@/lib/estilos';

type Dados = {
    sistema: {
        id: number;
        nome: string;
        slug: string;
        url_de_avisos: string | null;
        ativo: boolean;
        dominios: string;
        ips_permitidos: string;
        tokenPrefixo: string | null;
        tokenGeradoEm: string | null;
        ultimoUso: string | null;
        temSegredo: boolean;
    };
    ligacoes: {
        id: number;
        empresa_id: number;
        empresa: string;
        id_externo: string;
        url_de_avisos: string | null;
        ativo: boolean;
    }[];
    avisos: {
        id: number;
        evento: string;
        situacao: string;
        tentativas: number;
        erro: string | null;
        quando: string;
    }[];
};

/**
 * Sistemas › Conectus › Painel do Conectus › Sistemas ligados › um sistema: os domínios que podem
 * exibir o Conectus embutido, os IPs aceitos na API, o endereço padrão dos avisos, o token da API
 * e o segredo dos avisos (mostrados uma única vez). Os dados ficam no Conectus.
 */
const props = defineProps<{
    sistema: { id: number; nome: string };
    ligado: number;
    dados: Dados;
    credencialNova?: { tipo: 'token' | 'segredo'; valor: string } | null;
}>();

const pagina = usePage();
const administrador = computed(
    () => !!pagina.props.auth.usuario?.administrador,
);
const base = computed(
    () =>
        `/sistemas/${props.sistema.id}/painel/sistemas-ligados/${props.ligado}`,
);
const ligado = computed(() => props.dados.sistema);
const ligacoes = computed(() => props.dados.ligacoes);
const avisos = computed(() => props.dados.avisos);

const dados = useForm({
    nome: props.dados.sistema.nome,
    dominios: props.dados.sistema.dominios,
    ips_permitidos: props.dados.sistema.ips_permitidos,
    url_de_avisos: props.dados.sistema.url_de_avisos ?? '',
    ativo: props.dados.sistema.ativo,
});

function salvar(): void {
    dados.put(base.value, {
        preserveScroll: true,
        onSuccess: () => dados.defaults(),
    });
}

function descartar(): void {
    dados.reset();
    dados.clearErrors();
}

async function gerar(tipo: 'token' | 'segredo'): Promise<void> {
    const aviso =
        tipo === 'token'
            ? {
                  titulo: 'Gerar um token novo?',
                  descricao: 'O atual para de funcionar na hora.',
              }
            : {
                  titulo: 'Gerar um segredo novo?',
                  descricao:
                      'O sistema precisa passar a usar o novo para validar os avisos.',
              };

    if (await confirmar({ ...aviso, confirmar: 'Gerar', perigo: true })) {
        router.post(`${base.value}/${tipo}`, {}, { preserveScroll: true });
    }
}

async function revogar(): Promise<void> {
    if (
        await confirmar({
            titulo: 'Revogar o token?',
            descricao: 'A API passa a recusar este sistema.',
            confirmar: 'Revogar',
            perigo: true,
        })
    ) {
        router.delete(`${base.value}/token`, { preserveScroll: true });
    }
}

async function copiar(texto: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(texto);
        toast.success('Copiado.');
    } catch {
        await mostrarParaCopiar(texto);
    }
}
</script>

<template>
    <Head :title="ligado.nome" />

    <CabecalhoDaPagina
        :sobretitulo="`Sistemas › ${sistema.nome} › Sistemas ligados`"
        :titulo="ligado.nome"
    >
        <template #acoes>
            <Button variant="outline" as-child
                ><Link :href="`/sistemas/${sistema.id}/painel?aba=sistemas`"
                    ><ArrowLeft /> Sistemas ligados</Link
                ></Button
            >
        </template>
    </CabecalhoDaPagina>

    <div
        v-if="credencialNova"
        class="space-y-2 rounded-lg border border-aviso bg-aviso-suave p-4 text-sm"
        data-test="credencial-nova"
    >
        <p class="font-semibold text-aviso">
            {{
                credencialNova.tipo === 'token'
                    ? 'Token da API'
                    : 'Segredo dos avisos'
            }}: copie agora, ele não aparece de novo.
        </p>
        <div class="flex items-center gap-2">
            <code
                class="flex-1 truncate rounded bg-card px-2 py-1.5 font-mono text-xs"
                data-test="valor-credencial"
                >{{ credencialNova.valor }}</code
            >
            <Button
                size="sm"
                variant="outline"
                @click="copiar(credencialNova.valor)"
                ><Copy /> Copiar</Button
            >
        </div>
    </div>

    <CardDeSecao titulo="Configuração">
        <form class="grid gap-4 md:grid-cols-2" @submit.prevent="salvar">
            <fieldset :disabled="!administrador" class="contents">
                <Campo rotulo="Nome" para="nome" :erro="dados.errors.nome">
                    <Input id="nome" v-model="dados.nome" required />
                </Campo>
                <Campo
                    rotulo="Endereço padrão dos avisos (webhook do sistema)"
                    para="url_de_avisos"
                    :erro="dados.errors.url_de_avisos"
                    ajuda="Onde o Conectus avisa mudanças, como o cliente que pediu para sair do marketing. Cada ligação com empresa pode ter o próprio endereço (veja Ligações com empresas); este só vale para a ligação que não tiver."
                >
                    <Input
                        id="url_de_avisos"
                        v-model="dados.url_de_avisos"
                        placeholder="Endereço completo, com https"
                    />
                </Campo>
                <Campo
                    rotulo="Domínios que podem exibir o Conectus (um por linha)"
                    para="dominios"
                    :erro="dados.errors.dominios"
                    ajuda="Endereço completo, com https e sem caminho (ex.: o endereço do Encorpus). Fora deles o navegador recusa abrir o Conectus embutido."
                >
                    <textarea
                        id="dominios"
                        v-model="dados.dominios"
                        rows="3"
                        :class="classeDoCampo"
                        required
                    />
                </Campo>
                <Campo
                    rotulo="IPs permitidos na API (opcional, um por linha)"
                    para="ips_permitidos"
                    :erro="dados.errors.ips_permitidos"
                    ajuda="Em branco: qualquer IP com o token."
                >
                    <textarea
                        id="ips_permitidos"
                        v-model="dados.ips_permitidos"
                        rows="3"
                        :class="classeDoCampo"
                    />
                </Campo>
                <Label class="flex items-center gap-3"
                    ><Checkbox v-model="dados.ativo" /> Sistema ativo</Label
                >
            </fieldset>
            <div v-if="administrador" class="md:col-span-2">
                <BarraDeAcoes
                    registro="sistema ligado"
                    :alterado="dados.isDirty"
                    :processando="dados.processing"
                    @descartar="descartar"
                />
            </div>
        </form>
    </CardDeSecao>

    <template v-if="ligado">
        <CardDeSecao
            titulo="Credenciais"
            descricao="Guardamos só o hash do token: ao gerar, ele aparece uma única vez."
        >
            <div class="grid gap-6 text-sm md:grid-cols-2">
                <div class="space-y-2">
                    <p class="font-medium">Token da API</p>
                    <p class="text-muted-foreground">
                        <template v-if="ligado.tokenPrefixo">
                            {{ ligado.tokenPrefixo }}… · gerado
                            {{ dataEHora(ligado.tokenGeradoEm) }} · último uso
                            {{ dataEHora(ligado.ultimoUso) }}
                        </template>
                        <template v-else>Nenhum token ativo.</template>
                    </p>
                    <div v-if="administrador" class="flex gap-2">
                        <Button
                            size="sm"
                            data-test="gerar-token"
                            @click="gerar('token')"
                            ><KeyRound /> Gerar token</Button
                        >
                        <Button
                            v-if="ligado.tokenPrefixo"
                            size="sm"
                            variant="outline"
                            @click="revogar"
                            ><ShieldOff /> Revogar</Button
                        >
                    </div>
                </div>
                <div class="space-y-2">
                    <p class="font-medium">Segredo dos avisos</p>
                    <p class="text-muted-foreground">
                        Assina os avisos (cabeçalho X-Conectus-Assinatura,
                        HMAC-SHA256).
                        {{
                            ligado.temSegredo
                                ? 'Gerado.'
                                : 'Ainda não gerado: sem ele, nenhum aviso é enviado.'
                        }}
                    </p>
                    <Button
                        v-if="administrador"
                        size="sm"
                        variant="outline"
                        @click="gerar('segredo')"
                        ><KeyRound /> Gerar segredo</Button
                    >
                </div>
            </div>
        </CardDeSecao>

        <CardDeSecao
            titulo="Ligações com empresas"
            descricao="Cada ligação tem o próprio endereço de avisos. Sem endereço na ligação, vale o endereço padrão acima. Para mudar, abra a empresa (Empresas › a empresa › Sistemas › Painel do Conectus › Unidades e ligações)."
            sem-padding
        >
            <table
                v-if="ligacoes?.length"
                :class="classeDaTabela"
                data-test="ligacoes-do-sistema"
            >
                <thead>
                    <tr>
                        <th>Empresa</th>
                        <th>Identificador</th>
                        <th>Endereço dos avisos</th>
                        <th>Situação</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in ligacoes" :key="l.id">
                        <td>
                            <span class="font-medium">{{ l.empresa }}</span>
                        </td>
                        <td class="font-mono text-xs">{{ l.id_externo }}</td>
                        <td class="font-mono text-xs break-all">
                            <template v-if="l.url_de_avisos">{{
                                l.url_de_avisos
                            }}</template>
                            <span
                                v-else-if="ligado.url_de_avisos"
                                class="font-sans text-muted-foreground"
                                >Usa o endereço padrão</span
                            >
                            <span v-else class="font-sans text-muted-foreground"
                                >Sem endereço: não recebe avisos</span
                            >
                        </td>
                        <td>{{ l.ativo ? 'Ativa' : 'Desativada' }}</td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="px-5 py-6 text-sm text-muted-foreground">
                Nenhuma empresa ligada a este sistema.
            </p>
        </CardDeSecao>

        <CardDeSecao titulo="Últimos avisos enviados" sem-padding>
            <table v-if="avisos.length" :class="classeDaTabela">
                <thead>
                    <tr>
                        <th>Quando</th>
                        <th>Evento</th>
                        <th>Situação</th>
                        <th>Tentativas</th>
                        <th>Erro</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in avisos" :key="a.id">
                        <td class="tabular-nums">{{ dataEHora(a.quando) }}</td>
                        <td class="font-mono text-xs">{{ a.evento }}</td>
                        <td>{{ a.situacao }}</td>
                        <td>{{ a.tentativas }}</td>
                        <td class="text-xs text-muted-foreground">
                            {{ a.erro }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="px-5 py-6 text-sm text-muted-foreground">
                Nenhum aviso ainda.
            </p>
        </CardDeSecao>
    </template>
</template>
