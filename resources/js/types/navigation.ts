import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import type { Permission } from '@/types/enums.generated';

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    // Permission requise ; sans elle, l'entrée est visible de tout utilisateur connecté.
    permission?: Permission;
    // Compteur affiché à droite du titre ; rien tant qu’il est nul (accès refusé).
    count?: number | null;
    // L’entrée reste active sur les adresses filles (/conversations/{id}).
    matchChildren?: boolean;
};
