<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Pencil, RotateCcw, Search, SlidersHorizontal } from '@lucide/vue';
import { computed, ref } from 'vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import EstadoVazio from '@/components/base/EstadoVazio.vue';
import CampoDoValor from '@/components/ecossistema/CampoDoValor.vue';
import ValorResumido from '@/components/ecossistema/ValorResumido.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirmar } from '@/lib/confirmar';
import { copiaDoValor, textoDaOrigem } from '@/lib/valores';
import type {
    ConfiguracaoDoSistema,
    ItemNaConfiguracao,
    ValorDoItem,
} from '@/types/ecossistema';

/**
 * Os itens configuráveis de cada sistema num dos três níveis: o tipo PREENCHE, a área SOBREPÕE
 * e a empresa AJUSTA. Cada item mostra o que vale e de onde vem; "Limpar" volta a herdar.
 */
const props = defineProps<{
    blocos: ConfiguracaoDoSistema[];
    /** O endereço base das gravações (…/configuracao); o id do item vai no fim. */
    endereco: string;
    nivel: 'tipo' | 'area' | 'empresa';
    podeEditar: boolean;
    vazio?: string;
}>();

const busca = ref('');
const editando = ref<number | null>(null);
const rascunho = ref<ValorDoItem>(null);
const erro = ref<string | undefined>();
const gravando = ref(false);

const textoDoNivel = {
    tipo: 'Preenchido neste tipo',
    area: 'Sobreposto nesta área',
    empresa: 'Ajustado nesta empresa',
};

const filtrados = computed(() => {
    const termo = busca.value.trim().toLowerCase();

    return props.blocos
        .map((bloco) => ({
            ...bloco,
            grupos: agrupar(
                bloco.itens.filter(
                    (i) =>
                        !termo ||
                        `${i.rotulo} ${i.chave} ${i.grupo ?? ''} ${i.ajuda ?? ''}`
                            .toLowerCase()
                            .includes(termo),
                ),
            ),
        }))
        .filter((bloco) => bloco.grupos.length);
});

function agrupar(
    itens: ItemNaConfiguracao[],
): { nome: string; itens: ItemNaConfiguracao[] }[] {
    const grupos = new Map<string, ItemNaConfiguracao[]>();

    for (const item of itens) {
        const nome = item.grupo ?? 'Outros';
        grupos.set(nome, [...(grupos.get(nome) ?? []), item]);
    }

    return [...grupos.entries()].map(([nome, lista]) => ({
        nome,
        itens: lista,
    }));
}

function editar(item: ItemNaConfiguracao): void {
    editando.value = item.id;
    erro.value = undefined;
    rascunho.value = copiaDoValor(
        item.especie,
        item.temProprio ? item.proprio : item.vale,
    );
}

function salvar(item: ItemNaConfiguracao): void {
    gravando.value = true;
    router.put(
        `${props.endereco}/${item.id}`,
        { valor: rascunho.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                editando.value = null;
            },
            onError: (erros) => {
                erro.value = erros.valor ?? Object.values(erros)[0];
            },
            onFinish: () => {
                gravando.value = false;
            },
        },
    );
}

async function limpar(item: ItemNaConfiguracao): Promise<void> {
    const ok = await confirmar({
        titulo: `Limpar «${item.rotulo}»?`,
        descricao:
            'O valor gravado aqui sai, e volta a valer o do nível de cima (o padrão do item, o tipo ou a área).',
        confirmar: 'Limpar',
    });

    if (ok) {
        router.delete(`${props.endereco}/${item.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <div class="space-y-4">
        <div class="relative max-w-sm">
            <Search
                class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="busca"
                class="pl-9"
                placeholder="Procurar item (rótulo, chave ou seção)"
                aria-label="Procurar item"
            />
        </div>

        <EstadoVazio
            v-if="!filtrados.length"
            :icone="SlidersHorizontal"
            titulo="Nenhum item"
            :descricao="
                busca
                    ? 'Nenhum item com esse texto.'
                    : (vazio ?? 'Nenhum sistema declarou itens configuráveis.')
            "
        />

        <CardDeSecao
            v-for="bloco in filtrados"
            :key="bloco.sistema.id"
            :titulo="bloco.sistema.nome"
            :descricao="`Itens declarados por ${bloco.sistema.nome}`"
            sem-padding
            :data-test="`configuracao-${bloco.sistema.codigo}`"
        >
            <div v-for="grupo in bloco.grupos" :key="grupo.nome">
                <h3
                    class="border-b border-border bg-muted/40 px-5 py-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    {{ grupo.nome }}
                </h3>
                <div
                    v-for="item in grupo.itens"
                    :key="item.id"
                    class="grid gap-3 border-b border-border px-5 py-4 last:border-b-0 md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]"
                    :data-test="`item-${bloco.sistema.codigo}-${item.chave}`"
                >
                    <div class="min-w-0 space-y-1">
                        <p class="font-medium">{{ item.rotulo }}</p>
                        <p v-if="item.ajuda" class="text-xs text-muted-foreground">
                            {{ item.ajuda }}
                        </p>
                        <p class="font-mono text-[11px] text-muted-foreground">
                            {{ item.chave }}
                        </p>
                        <Badge
                            v-if="nivel === 'empresa' && !item.empresaAjusta"
                            variant="secondary"
                            >Vale para o tipo inteiro</Badge
                        >
                    </div>

                    <div class="min-w-0 space-y-2 text-sm">
                        <template v-if="editando === item.id">
                            <CampoDoValor
                                :id="`valor-${item.id}`"
                                v-model="rascunho"
                                :especie="item.especie"
                            />
                            <InputError :message="erro" />
                            <div class="flex gap-2">
                                <Button
                                    size="sm"
                                    :disabled="gravando"
                                    @click="salvar(item)"
                                    >Salvar</Button
                                >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="editando = null"
                                    >Cancelar</Button
                                >
                            </div>
                        </template>
                        <template v-else>
                            <ValorResumido
                                :especie="item.especie"
                                :valor="item.vale"
                            />
                            <div class="flex flex-wrap items-center gap-2">
                                <Badge
                                    :variant="
                                        item.temProprio ? 'soft' : 'secondary'
                                    "
                                    >{{
                                        item.temProprio
                                            ? textoDoNivel[nivel]
                                            : textoDaOrigem(
                                                  item.origem,
                                                  item.origemNome,
                                              )
                                    }}</Badge
                                >
                                <template v-if="podeEditar && item.editavel">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="editar(item)"
                                        ><Pencil />
                                        {{
                                            item.temProprio
                                                ? 'Editar'
                                                : nivel === 'tipo'
                                                  ? 'Preencher'
                                                  : nivel === 'area'
                                                    ? 'Sobrepor'
                                                    : 'Ajustar'
                                        }}</Button
                                    >
                                </template>
                                <Button
                                    v-if="podeEditar && item.temProprio"
                                    size="sm"
                                    variant="ghost"
                                    @click="limpar(item)"
                                    ><RotateCcw /> Limpar</Button
                                >
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </CardDeSecao>
    </div>
</template>
