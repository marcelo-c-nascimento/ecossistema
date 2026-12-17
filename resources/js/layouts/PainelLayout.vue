<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Boxes,
    Building2,
    CloudDownload,
    ConciergeBell,
    History,
    LayoutGrid,
    LogOut,
    UserCog,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import DialogoDaTela from '@/components/base/DialogoDaTela.vue';
import MarcaEcossistema from '@/components/base/MarcaEcossistema.vue';
import { Toaster } from '@/components/ui/sonner';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';

type ItemDoMenu = {
    titulo: string;
    href: string;
    icone: Component;
    exato?: boolean;
};

const pagina = usePage();
const usuario = computed(() => pagina.props.auth.usuario);

const antes = computed<ItemDoMenu[]>(() => [
    { titulo: 'Início', href: '/', icone: LayoutGrid, exato: true },
    { titulo: 'Empresas', href: '/empresas', icone: Building2 },
    { titulo: 'Sistemas', href: '/sistemas', icone: Boxes },
    { titulo: 'Importação', href: '/importacao', icone: CloudDownload },
]);

/** Uma entrada para cada item marcado como Serviço (vem do cadastro de Sistemas). */
const servicos = computed<ItemDoMenu[]>(() =>
    (pagina.props.servicos ?? []).map((s) => ({
        titulo: s.nome,
        href: `/servicos/${s.codigo}`,
        icone: ConciergeBell,
    })),
);

const depois = computed<ItemDoMenu[]>(() => [
    ...(usuario.value?.administrador
        ? [{ titulo: 'Usuários', href: '/usuarios', icone: Users }]
        : []),
    { titulo: 'Registros', href: '/registros', icone: History },
    { titulo: 'Minha conta', href: '/conta/seguranca', icone: UserCog },
]);

const todos = computed(() => [
    ...antes.value,
    ...servicos.value,
    ...depois.value,
]);

function ativo(href: string, exato?: boolean): boolean {
    const caminho = pagina.url.split('?')[0];

    if (href === '/conta/seguranca') {
        return caminho.startsWith('/conta/');
    }

    return exato
        ? caminho === href
        : caminho === href || caminho.startsWith(`${href}/`);
}

const classeDoItem = (item: ItemDoMenu) =>
    cn(
        'flex items-center gap-3 rounded-md px-3 py-2 text-sm transition-colors hover:bg-sidebar-accent',
        ativo(item.href, item.exato) &&
            'bg-sidebar-accent font-semibold text-sidebar-primary',
    );

function sair(): void {
    router.post(logout().url);
}
</script>

<template>
    <div class="flex min-h-svh bg-background">
        <aside
            class="sticky top-0 hidden h-svh w-64 shrink-0 flex-col overflow-y-auto bg-sidebar px-3 py-5 text-sidebar-foreground md:flex"
        >
            <div class="px-3 pb-6">
                <MarcaEcossistema claro />
            </div>
            <nav
                class="flex flex-1 flex-col gap-1"
                aria-label="Menu do Ecossistema"
            >
                <Link
                    v-for="item in antes"
                    :key="item.href"
                    :href="item.href"
                    :class="classeDoItem(item)"
                >
                    <component :is="item.icone" class="size-4" />
                    {{ item.titulo }}
                </Link>

                <div class="mt-3" data-test="grupo-servicos">
                    <p
                        class="px-3 pb-1 text-xs font-semibold tracking-wide text-sidebar-muted uppercase"
                    >
                        Serviços
                    </p>
                    <Link
                        v-for="item in servicos"
                        :key="item.href"
                        :href="item.href"
                        :class="classeDoItem(item)"
                    >
                        <component :is="item.icone" class="size-4" />
                        {{ item.titulo }}
                    </Link>
                    <p
                        v-if="!servicos.length"
                        class="px-3 py-2 text-xs text-sidebar-muted"
                    >
                        Nenhum item marcado como Serviço.
                    </p>
                </div>

                <div class="mt-3 flex flex-col gap-1">
                    <Link
                        v-for="item in depois"
                        :key="item.href"
                        :href="item.href"
                        :class="classeDoItem(item)"
                    >
                        <component :is="item.icone" class="size-4" />
                        {{ item.titulo }}
                    </Link>
                </div>
            </nav>
            <p
                class="px-3 pt-4 text-xs break-all text-sidebar-muted"
                data-test="versao"
            >
                Versão {{ pagina.props.versao }}
            </p>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header
                class="flex min-h-14 flex-wrap items-center justify-between gap-3 border-b border-border bg-card px-4 py-2 md:h-14 md:flex-nowrap md:py-0 md:px-8"
            >
                <div class="md:hidden"><MarcaEcossistema /></div>
                <nav class="flex flex-wrap gap-x-3 gap-y-1 text-sm md:hidden">
                    <Link
                        v-for="item in todos"
                        :key="item.href"
                        :href="item.href"
                        class="whitespace-nowrap"
                        >{{ item.titulo }}</Link
                    >
                </nav>
                <div class="ml-auto flex items-center gap-3 text-sm">
                    <Link
                        href="/conta/perfil"
                        class="text-muted-foreground hover:text-foreground"
                        >{{ usuario?.nome }}
                        <span class="text-xs"
                            >({{
                                usuario?.papel === 'administrador'
                                    ? 'Administrador'
                                    : 'Suporte'
                            }})</span
                        ></Link
                    >
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                        @click="sair"
                    >
                        <LogOut class="size-4" /> Sair
                    </button>
                </div>
            </header>
            <main
                class="mx-auto w-full max-w-6xl flex-1 space-y-6 px-4 py-8 md:px-8"
            >
                <slot />
            </main>
        </div>
        <Toaster rich-colors position="top-right" />
        <DialogoDaTela />
    </div>
</template>
