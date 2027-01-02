import type { Directive } from 'vue';
import type { Activity } from '@/composables/useActivity';
import type { Auth } from '@/types/auth';
import type { FlashToast } from '@/types/ui';

// Vite's env types are global interfaces: a `declare module 'vite/client'` block does not merge into them.
// strictImportMetaEnv makes an undeclared VITE_* key an error instead of `any`.
declare global {
    interface ViteTypeOptions {
        strictImportMetaEnv: unknown;
    }

    interface ImportMetaEnv {
        readonly VITE_APP_NAME?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            /** The public demo (DEMO_MODE): made-up data, AI by rules. */
            demo: boolean;
            auth: Auth;
            sidebarOpen: boolean;
            repliesNeedingYou: number;
            ai: {
                paused: boolean;
                reason: 'owner' | 'day_budget' | 'month_budget' | null;
                today: number;
                month: number;
                budget_day: number | null;
                budget_month: number | null;
            } | null;
            activity: Activity | null;
            [key: string]: unknown;
        };
        flashDataType: {
            toast?: FlashToast;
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
