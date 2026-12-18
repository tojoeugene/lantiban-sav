import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import type { Permission } from '@/types/enums.generated';

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    // Permission requise ; sans elle, l'entrée est visible de tout utilisateur connecté.
    permission?: Permission;
};
