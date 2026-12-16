import { createInertiaApp, router } from '@inertiajs/vue3';
import type { Page } from '@inertiajs/core';
import { toast } from 'vue-sonner';
import { initializeTheme } from '@/composables/useAppearance';
import AuthLayout from '@/layouts/AuthLayout.vue';
import PainelLayout from '@/layouts/PainelLayout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import type { FlashToast } from '@/types/ui';

const appName = import.meta.env.VITE_APP_NAME || 'Ecossistema';

void createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    // Fora do login, toda tela usa o layout do Ecossistema (menu lateral).
    layout: (name) => (name.startsWith('auth/') ? AuthLayout : PainelLayout),
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#1F6F7A',
    },
});

// Avisos (toast) vindos do servidor: cada aviso aparece uma vez só, pela identidade que o
// servidor dá a cada um (o mesmo "salvo" duas vezes seguidas chega com outra identidade).
const avisosMostrados = new Set<string>();

function mostrarAviso(pagina: Page): void {
    const aviso = pagina.props.toast as (FlashToast & { id?: string }) | null;

    if (aviso?.id && !avisosMostrados.has(aviso.id)) {
        avisosMostrados.add(aviso.id);
        toast[aviso.type](aviso.message);
    }
}

router.on('navigate', (evento) => mostrarAviso(evento.detail.page));
router.on('success', (evento) => mostrarAviso(evento.detail.page));

initializeTheme();
initializeFlashToast();
