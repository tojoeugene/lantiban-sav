import type { Directive } from 'vue';
import type { Auth } from '@/types/auth';
import type { NotificationItem } from '@/types/notifications';
import type { Tag } from '@/types/tags';
import type { FlashData } from '@/types/ui';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        // Connexion Reverb du navigateur (Q49 §8) ; la clé vide désactive le temps réel.
        readonly VITE_REVERB_APP_KEY?: string;
        readonly VITE_REVERB_HOST?: string;
        readonly VITE_REVERB_PORT?: string;
        readonly VITE_REVERB_SCHEME?: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        flashDataType: FlashData;
        sharedPageProps: {
            name: string;
            auth: Auth;
            app: {
                displayTimezone: string;
            };
            navigation: {
                openConversations: number | null;
                openTickets: number | null;
                hasUnreadNotifications: boolean;
            };
            // Les 10 dernières, présentes seulement après l'ouverture de la cloche.
            notificationBell?: NotificationItem[];
            // Choix des menus de tags, présents seulement après leur ouverture (Q66).
            tagOptions?: Tag[];
            // Canaux temps réel à écouter (Q49 §1), nul hors connexion.
            realtime: {
                user: string;
                conversations: string[];
                // Conversations sans équipe, pour l'accès global seulement (Q49 §13).
                unrouted: string | null;
                // Canaux des tickets, une par équipe suivie (Q63).
                tickets: string[];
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
