import type { Directive } from 'vue';
import type {
    ResultadoDoEnvio,
    ServicoNoMenu,
    UsuarioLogado,
} from '@/types/ecossistema';
import type { FlashToast } from '@/types/ui';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: { usuario: UsuarioLogado | null };
            /** As entradas do grupo "Serviços" do menu. */
            servicos: ServicoNoMenu[];
            toast: FlashToast | null;
            /** O resultado do envio a cada sistema (suspender, reativar, módulos). */
            resultados: ResultadoDoEnvio[] | null;
            /** A versão do código do Ecossistema em execução. */
            versao: string;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
