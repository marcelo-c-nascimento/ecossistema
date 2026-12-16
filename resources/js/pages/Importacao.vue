<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Check, CloudDownload, Save } from '@lucide/vue';
import { computed, ref } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import EstadoVazio from '@/components/base/EstadoVazio.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useListaDaTela } from '@/composables/useListaDaTela';
import { confirmar } from '@/lib/confirmar';
import { classeDaTabela, dataEHora } from '@/lib/estilos';
import type { EstadoDaLista } from '@/lib/listas';
import type { Paginado } from '@/types/ecossistema';

type Contagens = {
    empresas_novas: number;
    contratacoes_novas: number;
    ja_existem: number;
    atualizadas: number;
    sistemas_lidos: number;
    sistemas_sem_resposta: number;
    divergencias: number;
};

type ResumoDaImportacao = {
    id: number;
    quem: string;
    situacao: 'previa' | 'gravada';
    quando: string;
    contagens: Contagens;
};

type Divergencia = {
    id: number;
    tipo: string;
    tipoRotulo: string;
    sistema: string | null;
    identificador: string | null;
    empresa: { id: number; nome: string; codigo: string } | null;
    descricao: string;
    quando: string;
    vistaEm: string | null;
    conferidaEm: string | null;
    conferidaPor: string | null;
};

const props = defineProps<{
    ultima: ResumoDaImportacao | null;
    previa:
        | (ResumoDaImportacao & {
              plano: {
                  acoes: { tipo: string; descricao: string }[];
                  divergencias: { descricao: string }[];
                  contagens: Contagens;
              };
          })
        | null;
    abertas: number;
    filtro: 'abertas' | 'todas';
    divergencias: Paginado<Divergencia>;
    lista: EstadoDaLista;
}>();

const pagina = usePage();
const administrador = computed(
    () => !!pagina.props.auth.usuario?.administrador,
);
const lista = useListaDaTela(() => props.lista);
const lendo = ref(false);
const gravando = ref(false);

function pedirPrevia(): void {
    lendo.value = true;
    router.post(
        '/importacao/previa',
        {},
        { preserveScroll: true, onFinish: () => (lendo.value = false) },
    );
}

async function gravar(): Promise<void> {
    if (!props.previa) {
        return;
    }

    const ok = await confirmar({
        titulo: 'Gravar a importação?',
        descricao: `Grava exatamente o que a prévia mostra: ${props.previa.contagens.empresas_novas} empresa(s) nova(s) e ${props.previa.contagens.contratacoes_novas} ligação(ões) nova(s). Tudo fica nos Registros.`,
        confirmar: 'Gravar',
    });

    if (ok) {
        gravando.value = true;
        router.post(
            `/importacao/${props.previa.id}/gravar`,
            {},
            { preserveScroll: true, onFinish: () => (gravando.value = false) },
        );
    }
}

function conferir(d: Divergencia): void {
    router.put(
        `/importacao/divergencias/${d.id}/conferida`,
        {},
        { preserveScroll: true },
    );
}

function verFiltro(filtro: 'abertas' | 'todas'): void {
    router.get('/importacao', filtro === 'todas' ? { ver: 'todas' } : {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const marcas: Record<
    string,
    { texto: string; cor: 'success' | 'soft' | 'secondary' }
> = {
    criar_empresa: { texto: 'Cria', cor: 'success' },
    ligar: { texto: 'Liga', cor: 'success' },
    atualizar: { texto: 'Atualiza', cor: 'soft' },
    ja_existe: { texto: 'Já existe', cor: 'secondary' },
};

function resumo(c: Contagens): string {
    return `${c.empresas_novas} empresa(s) nova(s), ${c.contratacoes_novas} ligação(ões) nova(s), ${c.ja_existem} já existia(m), ${c.atualizadas} atualizada(s), ${c.divergencias} divergência(s)`;
}
</script>

<template>
    <Head title="Importação" />
    <CabecalhoDaPagina
        sobretitulo="Ecossistema MarkCel"
        titulo="Importação"
        descricao="Traz para o Ecossistema as empresas que já estão nos sistemas (as ligadas do jeito antigo). Primeiro mostra o que vai fazer; só grava quando você confirmar. Pode repetir: nada duplica."
    >
        <template v-if="administrador" #acoes>
            <Button
                :disabled="lendo"
                data-test="pedir-previa"
                @click="pedirPrevia"
                ><CloudDownload />
                {{ lendo ? 'Lendo os sistemas...' : 'Ver a prévia' }}</Button
            >
        </template>
    </CabecalhoDaPagina>
    <InputError
        :message="pagina.props.errors?.importacao as string | undefined"
    />

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="min-w-0 rounded-lg border border-border bg-card p-5">
            <p class="text-xs text-muted-foreground uppercase">
                Última importação
            </p>
            <template v-if="ultima">
                <p class="text-lg font-semibold" data-test="ultima-importacao">
                    {{ dataEHora(ultima.quando) }}
                </p>
                <p class="text-sm text-muted-foreground">
                    por {{ ultima.quem }}: {{ resumo(ultima.contagens) }}.
                </p>
            </template>
            <p v-else class="text-sm text-muted-foreground">
                Nunca foi gravada uma importação.
            </p>
        </div>
        <div class="min-w-0 rounded-lg border border-border bg-card p-5">
            <p class="text-xs text-muted-foreground uppercase">
                Divergências para conferir
            </p>
            <p class="text-3xl font-semibold" data-test="divergencias-abertas">
                {{ abertas }}
            </p>
            <p class="text-sm text-muted-foreground">
                Diferenças entre os sistemas que a equipe precisa olhar.
            </p>
        </div>
    </div>

    <CardDeSecao
        v-if="previa"
        :titulo="`Prévia de ${dataEHora(previa.quando)}`"
        :descricao="`${resumo(previa.contagens)}. Nada foi gravado ainda.`"
        data-test="previa"
    >
        <template v-if="administrador" #acao>
            <Button :disabled="gravando" data-test="gravar" @click="gravar"
                ><Save /> Gravar</Button
            >
        </template>
        <p
            v-if="previa.contagens.sistemas_sem_resposta"
            class="mb-3 rounded-md border border-aviso/30 bg-aviso-suave px-3 py-2 text-sm"
        >
            {{ previa.contagens.sistemas_sem_resposta }} sistema(s) não
            responderam: as empresas deles ficaram de fora (veja as divergências
            abaixo).
        </p>
        <ul class="space-y-1.5 text-sm">
            <li
                v-for="(a, i) in previa.plano.acoes"
                :key="i"
                class="flex items-start gap-2"
            >
                <Badge
                    :variant="marcas[a.tipo]?.cor ?? 'secondary'"
                    class="mt-0.5"
                    >{{ marcas[a.tipo]?.texto ?? a.tipo }}</Badge
                >
                <span class="min-w-0">{{ a.descricao }}</span>
            </li>
            <li v-if="!previa.plano.acoes.length" class="text-muted-foreground">
                Nada a fazer.
            </li>
        </ul>
        <template v-if="previa.plano.divergencias.length">
            <p class="mt-4 mb-1.5 text-sm font-medium">
                Divergências que a importação vai registrar
            </p>
            <ul class="list-disc space-y-1 pl-5 text-sm">
                <li v-for="(d, i) in previa.plano.divergencias" :key="i">
                    {{ d.descricao }}
                </li>
            </ul>
        </template>
    </CardDeSecao>

    <CardDeSecao
        titulo="Divergências"
        descricao="Nome diferente entre os sistemas, ligação para empresa que não existe, conexão inativa, identificador repetido, sistema que não respondeu e empresas casadas pelo nome."
        sem-padding
    >
        <template #acao>
            <div class="flex gap-1 text-sm">
                <Button
                    size="sm"
                    :variant="filtro === 'abertas' ? 'default' : 'ghost'"
                    @click="verFiltro('abertas')"
                    >Para conferir</Button
                >
                <Button
                    size="sm"
                    :variant="filtro === 'todas' ? 'default' : 'ghost'"
                    @click="verFiltro('todas')"
                    >Todas</Button
                >
            </div>
        </template>
        <template v-if="divergencias.total > 0">
            <table :class="classeDaTabela">
                <thead>
                    <tr>
                        <TituloDaColuna coluna="quando" :lista="lista"
                            >Quando</TituloDaColuna
                        >
                        <TituloDaColuna coluna="tipo" :lista="lista"
                            >Tipo</TituloDaColuna
                        >
                        <TituloDaColuna coluna="empresa" :lista="lista"
                            >Empresa</TituloDaColuna
                        >
                        <th>O quê</th>
                        <th class="w-px"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="d in divergencias.data"
                        :key="d.id"
                        :data-test="`divergencia-${d.id}`"
                    >
                        <td class="whitespace-nowrap tabular-nums">
                            {{ dataEHora(d.vistaEm ?? d.quando) }}
                        </td>
                        <td class="whitespace-nowrap">
                            <Badge variant="warning">{{ d.tipoRotulo }}</Badge>
                        </td>
                        <td class="min-w-36">
                            <Link
                                v-if="d.empresa"
                                :href="`/empresas/${d.empresa.id}?aba=sistemas`"
                                class="font-medium hover:text-primary"
                                >{{ d.empresa.nome }}</Link
                            >
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td class="min-w-64">{{ d.descricao }}</td>
                        <td class="whitespace-nowrap">
                            <span
                                v-if="d.conferidaEm"
                                class="text-xs text-muted-foreground"
                                >Conferida por {{ d.conferidaPor ?? '—' }} em
                                {{ dataEHora(d.conferidaEm) }}</span
                            >
                            <Button
                                v-else-if="administrador"
                                size="sm"
                                variant="outline"
                                :data-test="`conferir-${d.id}`"
                                @click="conferir(d)"
                                ><Check /> Marcar como conferida</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
            <RodapeDaLista :pagina="divergencias" :lista="lista" />
        </template>
        <EstadoVazio
            v-else
            :icone="Check"
            titulo="Nenhuma divergência"
            :descricao="
                filtro === 'abertas'
                    ? 'Nada para conferir.'
                    : 'Nenhuma importação achou divergências.'
            "
        />
    </CardDeSecao>
</template>
