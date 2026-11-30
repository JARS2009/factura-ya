import type { Directive } from 'vue';
import type { Auth } from '@/types/auth';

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
            auth: Auth;
            isCentral: boolean;
            centralDomain: string;
            currentTenant: {
                id: string;
                name: string;
                subdomain: string | null;
                email: string | null;
            } | null;
            sidebarOpen: boolean;
            contexto?: {
                empresa_id: number | null;
                empresa_nombre: string | null;
                empresa_logo_url?: string | null;
                sucursal_id: number | null;
                sucursal_nombre: string | null;
                tiene_multiples_contextos: boolean;
            } | null;
            plan?: {
                comprobantes_usados: number;
                comprobantes_maximo: number | null;
                comprobantes_restantes: number | null;
                expires_at: string | null;
                dias_restantes: number | null;
            } | null;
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
