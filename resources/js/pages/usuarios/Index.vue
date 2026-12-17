<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import CabecalhoDaPagina from '@/components/base/CabecalhoDaPagina.vue';
import CardDeSecao from '@/components/base/CardDeSecao.vue';
import RodapeDaLista from '@/components/listas/RodapeDaLista.vue';
import TituloDaColuna from '@/components/listas/TituloDaColuna.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useListaDaTela } from '@/composables/useListaDaTela';
import { classeDaTabela, dataEHora } from '@/lib/estilos';
import type { EstadoDaLista } from '@/lib/listas';
import type { Paginado } from '@/types/ecossistema';

const props = defineProps<{
    usuarios: Paginado<{
        id: number;
        nome: string;
        email: string;
        papel: string;
        ativo: boolean;
        doisFatores: boolean;
        ultimoAcesso: string | null;
    }>;
    lista: EstadoDaLista;
}>();

const lista = useListaDaTela(() => props.lista);
</script>

<template>
    <Head title="Usuários" />
    <CabecalhoDaPagina
        sobretitulo="Ecossistema MarkCel"
        titulo="Usuários"
        descricao="A equipe da MarkCel que entra no Ecossistema. Administrador: tudo. Suporte: chamados e consulta."
    >
        <template #acoes>
            <Button as-child
                ><Link href="/usuarios/novo"
                    ><Plus /> Novo usuário</Link
                ></Button
            >
        </template>
    </CabecalhoDaPagina>
    <CardDeSecao sem-padding>
        <table :class="classeDaTabela">
            <thead>
                <tr>
                    <TituloDaColuna coluna="nome" :lista="lista"
                        >Nome</TituloDaColuna
                    >
                    <TituloDaColuna coluna="papel" :lista="lista"
                        >Papel</TituloDaColuna
                    >
                    <th>Verificação em duas etapas</th>
                    <TituloDaColuna coluna="acesso" :lista="lista"
                        >Último acesso</TituloDaColuna
                    >
                    <TituloDaColuna coluna="ativo" :lista="lista"
                        >Situação</TituloDaColuna
                    >
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="u in usuarios.data"
                    :key="u.id"
                    class="hover:bg-muted/50"
                >
                    <td>
                        <Link
                            :href="`/usuarios/${u.id}`"
                            class="font-medium hover:text-primary"
                            >{{ u.nome }}</Link
                        >
                        <span class="block text-xs text-muted-foreground">{{
                            u.email
                        }}</span>
                    </td>
                    <td>{{ u.papel }}</td>
                    <td>{{ u.doisFatores ? 'Ativa' : 'Ainda não ativou' }}</td>
                    <td class="tabular-nums">
                        {{ dataEHora(u.ultimoAcesso) }}
                    </td>
                    <td>
                        <Badge :variant="u.ativo ? 'success' : 'secondary'">{{
                            u.ativo ? 'Ativo' : 'Desativado'
                        }}</Badge>
                    </td>
                </tr>
            </tbody>
        </table>
        <RodapeDaLista
            v-if="usuarios.total > 0"
            :pagina="usuarios"
            :lista="lista"
        />
    </CardDeSecao>
</template>
