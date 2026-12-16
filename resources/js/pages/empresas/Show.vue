<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Ban, Info, Play, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import Campo from '@/components/base/Campo.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import ConfiguracaoDosItens from '@/components/ecossistema/ConfiguracaoDosItens.vue';
import type {
    DadosDaEmpresa,
    TipoComAreas,
} from '@/components/ecossistema/FormularioDaEmpresa.vue';
import FormularioDaEmpresa from '@/components/ecossistema/FormularioDaEmpresa.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirmar } from '@/lib/confirmar';
import { classeDaTabela, classeDoSelect, dataEHora } from '@/lib/estilos';
import { cn } from '@/lib/utils';
import type { ConfiguracaoDoSistema, Registro } from '@/types/ecossistema';

type Aba = 'sistemas' | 'configuracao' | 'dados' | 'registros';

const props = defineProps<{
    aba: Aba;
    empresa: DadosDaEmpresa & {
        situacao: 'ativa' | 'suspensa';
        suspensa_em: string | null;
        motivo_da_suspensao: string | null;
        tipo: string;
        areasNomes: string[];
    };
    sistemas: {
        id: number;
        sistema: { id: number; nome: string; papeis: string[] };
        ligado: boolean;
        mudouEm: string | null;
        dentro: {
            id: number;
            nome: string;
            papeis: string[];
            ligado: boolean;
            mudouEm: string | null;
        }[];
    }[];
    sistemasParaContratar: { id: number; nome: string }[];
    configuracao: ConfiguracaoDoSistema[];
    registros: Registro[];
    tipos: TipoComAreas[];
    grupos: string[];
}>();

const pagina = usePage();
const administrador = computed(
    () => !!pagina.props.auth.usuario?.administrador,
);
const aba = ref<Aba>(props.aba);
const abas: { chave: Aba; rotulo: string }[] = [
    { chave: 'sistemas', rotulo: 'Sistemas' },
    { chave: 'configuracao', rotulo: 'Configuração' },
    { chave: 'dados', rotulo: 'Dados' },
    { chave: 'registros', rotulo: 'Registros' },
];

function abrir(chave: Aba): void {
    aba.value = chave;
    const url = new URL(window.location.href);
    url.searchParams.set('aba', chave);
    window.history.replaceState(window.history.state, '', url);
}

const base = computed(() => `/empresas/${props.empresa.id}`);
const contratar = useForm({ sistema_id: null as number | null });
const suspensao = useForm({ motivo: '' });
const suspendendo = ref(false);

function contratarSistema(): void {
    contratar.post(`${base.value}/sistemas`, {
        preserveScroll: true,
        onSuccess: () => contratar.reset(),
    });
}

function ligarSistema(id: number, ligado: boolean): void {
    router.put(
        `${base.value}/sistemas/${id}`,
        { ligado },
        { preserveScroll: true },
    );
}

function ligarDentro(contratacao: number, sistema: number, ligado: boolean): void {
    router.put(
        `${base.value}/sistemas/${contratacao}/dentro/${sistema}`,
        { ligado },
        { preserveScroll: true },
    );
}

async function tirar(id: number, nome: string): Promise<void> {
    const ok = await confirmar({
        titulo: `Tirar ${nome} desta empresa?`,
        descricao:
            'Sai o sistema e os subsistemas e serviços ligados dentro dele. Nesta etapa, isso só muda o registro no Ecossistema.',
        confirmar: 'Tirar',
        perigo: true,
    });

    if (ok) {
        router.delete(`${base.value}/sistemas/${id}`, { preserveScroll: true });
    }
}

function suspender(): void {
    suspensao.put(`${base.value}/suspender`, {
        preserveScroll: true,
        onSuccess: () => {
            suspendendo.value = false;
            suspensao.reset();
        },
    });
}

async function excluir(): Promise<void> {
    const ok = await confirmar({
        titulo: `Excluir ${props.empresa.nome}?`,
        descricao:
            'Saem o cadastro, os sistemas e a configuração da empresa no Ecossistema. Os registros ficam.',
        confirmar: 'Excluir',
        perigo: true,
    });

    if (ok) {
        router.delete(base.value);
    }
}
</script>

<template>
    <Head :title="empresa.nome" />
    <CabecalhoDaPagina
        sobretitulo="Empresas"
        :titulo="empresa.nome"
        :descricao="`Código ${empresa.codigo} · ${empresa.tipo}${empresa.areasNomes.length ? ` (${empresa.areasNomes.join(', ')})` : ''}${empresa.grupo ? ` · Grupo ${empresa.grupo}` : ''}`"
    >
        <template #acoes>
            <Badge
                :variant="empresa.situacao === 'ativa' ? 'success' : 'warning'"
                data-test="situacao"
                >{{ empresa.situacao === 'ativa' ? 'Ativa' : 'Suspensa' }}</Badge
            >
            <template v-if="administrador">
                <Button
                    v-if="empresa.situacao === 'ativa'"
                    variant="outline"
                    @click="suspendendo = !suspendendo"
                    ><Ban /> Suspender</Button
                >
                <Button
                    v-else
                    variant="outline"
                    @click="
                        router.put(`${base}/reativar`, {}, { preserveScroll: true })
                    "
                    ><Play /> Reativar</Button
                >
                <Button variant="outline" @click="excluir"
                    ><Trash2 /> Excluir</Button
                >
            </template>
        </template>
    </CabecalhoDaPagina>

    <div
        v-if="empresa.situacao === 'suspensa'"
        class="rounded-lg border border-aviso/30 bg-aviso-suave p-4 text-sm"
    >
        Suspensa em {{ dataEHora(empresa.suspensa_em) }}:
        {{ empresa.motivo_da_suspensao }}. Nesta etapa a suspensão só fica
        registrada aqui; suspender nos sistemas é a Etapa 2.
    </div>

    <form
        v-if="suspendendo"
        class="grid gap-3 rounded-lg border border-border bg-card p-4 sm:grid-cols-[1fr_auto] sm:items-end"
        @submit.prevent="suspender"
    >
        <Campo
            rotulo="Motivo da suspensão"
            para="motivo"
            :erro="suspensao.errors.motivo"
        >
            <Input
                id="motivo"
                v-model="suspensao.motivo"
                required
                maxlength="255"
            />
        </Campo>
        <Button type="submit" :disabled="suspensao.processing"
            >Suspender</Button
        >
    </form>

    <nav
        class="flex gap-1 border-b border-border"
        aria-label="Abas da empresa"
    >
        <button
            v-for="a in abas"
            :key="a.chave"
            type="button"
            :class="
                cn(
                    '-mb-px border-b-2 px-4 py-2 text-sm',
                    aba === a.chave
                        ? 'border-primary font-semibold text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground',
                )
            "
            :data-test="`aba-${a.chave}`"
            @click="abrir(a.chave)"
        >
            {{ a.rotulo }}
        </button>
    </nav>

    <template v-if="aba === 'sistemas'">
        <div
            class="flex gap-3 rounded-lg border border-primary/20 bg-primary-soft p-4 text-sm"
            data-test="aviso-etapa-2"
        >
            <Info class="mt-0.5 size-5 shrink-0 text-primary" />
            <p>
                Nesta etapa, contratar, ligar e desligar
                <strong>só registram a escolha</strong> no Ecossistema. Nada
                muda ainda dentro dos sistemas. A ligação automática (criar a
                empresa no sistema, as chaves e os endereços) chega na Etapa 2.
            </p>
        </div>

        <CardDeSecao
            v-for="c in sistemas"
            :key="c.id"
            :titulo="c.sistema.nome"
            :descricao="`Contratado${c.mudouEm ? ` · mudou em ${dataEHora(c.mudouEm)}` : ''}`"
            :data-test="`contratacao-${c.sistema.nome}`"
        >
            <template #acao>
                <label
                    class="inline-flex items-center gap-2 text-sm font-medium"
                >
                    <input
                        type="checkbox"
                        class="size-4 accent-primary"
                        :checked="c.ligado"
                        :disabled="!administrador"
                        @change="
                            ligarSistema(
                                c.id,
                                ($event.target as HTMLInputElement).checked,
                            )
                        "
                    />
                    {{ c.ligado ? 'Ligado' : 'Desligado' }}
                </label>
                <Button
                    v-if="administrador"
                    size="sm"
                    variant="ghost"
                    @click="tirar(c.id, c.sistema.nome)"
                    ><Trash2 /> Tirar</Button
                >
            </template>
            <p class="mb-3 text-sm text-muted-foreground">
                Subsistemas e serviços dentro de {{ c.sistema.nome }}:
            </p>
            <ul v-if="c.dentro.length" class="grid gap-2 sm:grid-cols-2">
                <li
                    v-for="d in c.dentro"
                    :key="d.id"
                    class="flex items-center justify-between gap-3 rounded-md border border-border px-3 py-2"
                    :data-test="`dentro-${c.sistema.nome}-${d.nome}`"
                >
                    <span>
                        <Link
                            :href="`/sistemas/${d.id}`"
                            class="font-medium hover:text-primary"
                            >{{ d.nome }}</Link
                        >
                        <span class="block text-xs text-muted-foreground">{{
                            d.papeis.join(', ')
                        }}</span>
                    </span>
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            class="size-4 accent-primary"
                            :checked="d.ligado"
                            :disabled="!administrador || !c.ligado"
                            @change="
                                ligarDentro(
                                    c.id,
                                    d.id,
                                    ($event.target as HTMLInputElement)
                                        .checked,
                                )
                            "
                        />
                        {{ d.ligado ? 'Ligado' : 'Desligado' }}
                    </label>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                Nenhum subsistema ou serviço pode ser ligado dentro de
                {{ c.sistema.nome }} (veja Sistemas › onde pode ser ligado).
            </p>
        </CardDeSecao>

        <p v-if="!sistemas.length" class="text-sm text-muted-foreground">
            A empresa ainda não tem nenhum sistema.
        </p>

        <form
            v-if="administrador && sistemasParaContratar.length"
            class="grid gap-3 rounded-lg border border-dashed border-border p-4 sm:grid-cols-[1fr_auto] sm:items-end"
            @submit.prevent="contratarSistema"
        >
            <Campo
                rotulo="Contratar sistema"
                para="contratar"
                :erro="contratar.errors.sistema_id"
            >
                <select
                    id="contratar"
                    v-model="contratar.sistema_id"
                    required
                    :class="classeDoSelect"
                >
                    <option :value="null" disabled>Escolha o sistema</option>
                    <option
                        v-for="s in sistemasParaContratar"
                        :key="s.id"
                        :value="s.id"
                    >
                        {{ s.nome }}
                    </option>
                </select>
            </Campo>
            <Button type="submit" :disabled="contratar.processing"
                ><Plus /> Contratar</Button
            >
        </form>
        <InputError
            :message="pagina.props.errors?.ligado as string | undefined"
        />
    </template>

    <section v-else-if="aba === 'configuracao'" class="space-y-3">
        <p class="text-sm text-muted-foreground">
            O que vale para esta empresa nos sistemas que ela tem ligados: o
            padrão do item, o que o tipo {{ empresa.tipo }} preenche e o que as
            áreas sobrepõem. A empresa só ajusta os itens marcados como
            ajustáveis.
        </p>
        <ConfiguracaoDosItens
            :blocos="configuracao"
            :endereco="`${base}/configuracao`"
            nivel="empresa"
            :pode-editar="administrador"
            vazio="Ligue um sistema que declare itens configuráveis (aba Sistemas)."
        />
    </section>

    <CardDeSecao v-else-if="aba === 'dados'">
        <FormularioDaEmpresa
            :key="JSON.stringify(empresa)"
            :empresa="empresa"
            :tipos="tipos"
            :grupos="grupos"
            :somente-leitura="!administrador"
        />
    </CardDeSecao>

    <CardDeSecao v-else titulo="O que foi feito nesta empresa" sem-padding>
        <table v-if="registros.length" :class="classeDaTabela">
            <tbody>
                <tr v-for="r in registros" :key="r.id">
                    <td class="whitespace-nowrap tabular-nums">
                        {{ dataEHora(r.quando) }}
                    </td>
                    <td class="whitespace-nowrap">{{ r.autor }}</td>
                    <td>{{ r.descricao }}</td>
                </tr>
            </tbody>
        </table>
        <p v-else class="px-5 py-4 text-sm text-muted-foreground">
            Nenhum registro.
        </p>
    </CardDeSecao>
</template>
