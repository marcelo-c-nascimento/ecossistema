<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import FormularioDoItem from '@/components/ecossistema/FormularioDoItem.vue';
import FormularioDoSistema from '@/components/ecossistema/FormularioDoSistema.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { confirmar } from '@/lib/confirmar';
import { classeDaTabela } from '@/lib/estilos';
import { ROTULO_DA_ESPECIE, resumoDoValor } from '@/lib/valores';
import type { EspecieDoItem, ItemConfiguravel } from '@/types/ecossistema';

type Item = ItemConfiguravel & { valores: number };

const props = defineProps<{
    sistema: {
        id: number;
        nome: string;
        codigo: string;
        descricao: string | null;
        e_sistema: boolean;
        e_subsistema: boolean;
        e_servico: boolean;
        papeis: string[];
        liga_em: number[];
        ligaEmNomes: string[];
        podemLigarAqui: { id: number; nome: string; papeis: string[] }[];
    };
    opcoesDeOndeLigar: { id: number; nome: string }[];
    itens: Item[];
    especies: { valor: EspecieDoItem; rotulo: string }[];
    empresas: {
        id: number;
        nome: string;
        codigo: string;
        tipo: string;
        situacao: string;
        como: string;
        ligado: boolean;
    }[];
}>();

const pagina = usePage();
const administrador = computed(() => pagina.props.auth.usuario?.administrador);
const declarando = ref(false);
const editando = ref<number | null>(null);

async function excluirItem(item: Item): Promise<void> {
    const ok = await confirmar({
        titulo: `Excluir o item «${item.rotulo}»?`,
        descricao: item.valores
            ? `Os ${item.valores} valor(es) preenchido(s) nos tipos, áreas e empresas saem junto.`
            : 'Nenhum tipo, área ou empresa preencheu este item.',
        confirmar: 'Excluir',
        perigo: true,
    });

    if (ok) {
        router.delete(`/sistemas/${props.sistema.id}/itens/${item.id}`, {
            preserveScroll: true,
        });
    }
}

async function excluir(): Promise<void> {
    const ok = await confirmar({
        titulo: `Excluir ${props.sistema.nome}?`,
        descricao:
            'Só dá para excluir sem nenhuma empresa. Os itens configuráveis e os valores preenchidos saem junto.',
        confirmar: 'Excluir',
        perigo: true,
    });

    if (ok) {
        router.delete(`/sistemas/${props.sistema.id}`);
    }
}
</script>

<template>
    <Head :title="sistema.nome" />
    <CabecalhoDaPagina
        sobretitulo="Sistemas"
        :titulo="sistema.nome"
        :descricao="sistema.descricao ?? undefined"
    >
        <template #acoes>
            <span class="flex flex-wrap gap-1">
                <Badge v-for="p in sistema.papeis" :key="p" variant="soft">{{
                    p
                }}</Badge>
            </span>
            <Button
                v-if="administrador"
                variant="outline"
                data-test="excluir-sistema"
                @click="excluir"
                ><Trash2 /> Excluir</Button
            >
        </template>
    </CabecalhoDaPagina>
    <InputError :message="pagina.props.errors?.sistema as string | undefined" />

    <CardDeSecao
        titulo="Empresas que têm"
        :descricao="`Para ligar ou desligar, abra a empresa (Empresas › a empresa › Sistemas).`"
        sem-padding
    >
        <table v-if="empresas.length" :class="classeDaTabela">
            <thead>
                <tr>
                    <th>Empresa</th>
                    <th>Tipo</th>
                    <th>Como</th>
                    <th>Situação</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="e in empresas" :key="`${e.id}-${e.como}`">
                    <td>
                        <Link
                            :href="`/empresas/${e.id}?aba=sistemas`"
                            class="font-medium hover:text-primary"
                            >{{ e.nome }}</Link
                        >
                        <span
                            class="block font-mono text-xs text-muted-foreground"
                            >{{ e.codigo }}</span
                        >
                    </td>
                    <td>{{ e.tipo }}</td>
                    <td>{{ e.como }}</td>
                    <td>
                        <Badge :variant="e.ligado ? 'success' : 'secondary'">{{
                            e.ligado ? 'Ligado' : 'Desligado'
                        }}</Badge>
                        <span
                            v-if="e.situacao !== 'Ativa'"
                            class="ml-2 text-xs text-muted-foreground"
                            >(empresa {{ e.situacao.toLowerCase() }})</span
                        >
                    </td>
                </tr>
            </tbody>
        </table>
        <p v-else class="px-5 py-4 text-sm text-muted-foreground">
            Nenhuma empresa tem {{ sistema.nome }} ainda.
        </p>
    </CardDeSecao>

    <CardDeSecao
        v-if="sistema.e_sistema"
        titulo="O que pode ser ligado dentro dele"
        descricao="Subsistemas e serviços que informam que podem ser ligados aqui."
    >
        <ul v-if="sistema.podemLigarAqui.length" class="space-y-1 text-sm">
            <li v-for="s in sistema.podemLigarAqui" :key="s.id">
                <Link :href="`/sistemas/${s.id}`" class="hover:text-primary">{{
                    s.nome
                }}</Link>
                <span class="text-muted-foreground">
                    ({{ s.papeis.join(', ') }})</span
                >
            </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">Nada ainda.</p>
    </CardDeSecao>

    <CardDeSecao
        titulo="Itens configuráveis"
        :descricao="`O que ${sistema.nome} declara: o tipo de empresa preenche, a área de atuação pode sobrepor e a empresa pode ajustar (se marcado). Item novo aparece na hora para preencher.`"
        sem-padding
    >
        <template v-if="administrador" #acao>
            <Button
                size="sm"
                data-test="declarar-item"
                @click="
                    declarando = true;
                    editando = null;
                "
                ><Plus /> Declarar item</Button
            >
        </template>
        <div v-if="declarando" class="p-5">
            <FormularioDoItem
                :sistema-id="sistema.id"
                :especies="especies"
                @fechar="declarando = false"
            />
        </div>
        <table v-if="itens.length" :class="classeDaTabela">
            <thead>
                <tr>
                    <th>Item</th>
                    <th>Espécie</th>
                    <th>Padrão</th>
                    <th>Empresa ajusta</th>
                    <th>Preenchido em</th>
                    <th v-if="administrador"></th>
                </tr>
            </thead>
            <tbody>
                <template v-for="item in itens" :key="item.id">
                    <tr :data-test="`item-${item.chave}`">
                        <td>
                            <span class="font-medium">{{ item.rotulo }}</span>
                            <span
                                class="block font-mono text-xs text-muted-foreground"
                                >{{ item.chave
                                }}{{ item.grupo ? ` · ${item.grupo}` : '' }}</span
                            >
                        </td>
                        <td class="whitespace-nowrap">
                            {{ ROTULO_DA_ESPECIE[item.especie] }}
                        </td>
                        <td class="max-w-xs truncate text-muted-foreground">
                            {{ resumoDoValor(item.especie, item.padrao) }}
                        </td>
                        <td>{{ item.empresaAjusta ? 'Sim' : 'Não' }}</td>
                        <td class="tabular-nums">{{ item.valores }}</td>
                        <td v-if="administrador" class="whitespace-nowrap">
                            <Button
                                size="sm"
                                variant="ghost"
                                :aria-label="`Editar ${item.rotulo}`"
                                @click="
                                    editando = item.id;
                                    declarando = false;
                                "
                                ><Pencil
                            /></Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                :aria-label="`Excluir ${item.rotulo}`"
                                @click="excluirItem(item)"
                                ><Trash2
                            /></Button>
                        </td>
                    </tr>
                    <tr v-if="editando === item.id">
                        <td :colspan="administrador ? 6 : 5">
                            <FormularioDoItem
                                :sistema-id="sistema.id"
                                :item="item"
                                :especies="especies"
                                @fechar="editando = null"
                            />
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
        <p v-else-if="!declarando" class="px-5 py-4 text-sm text-muted-foreground">
            {{ sistema.nome }} ainda não declarou itens configuráveis.
        </p>
    </CardDeSecao>

    <CardDeSecao titulo="Dados">
        <FormularioDoSistema
            :key="`${sistema.id}-${sistema.liga_em.join('-')}-${sistema.papeis.join('-')}`"
            :sistema="sistema"
            :opcoes-de-onde-ligar="opcoesDeOndeLigar"
            :somente-leitura="!administrador"
        />
    </CardDeSecao>
</template>
