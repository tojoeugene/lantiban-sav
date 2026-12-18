<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { LayoutDashboard } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavUser from '@/components/NavUser.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

// Les entrées s'ajoutent avec les stories suivantes, selon les permissions.
const items: NavItem[] = [
    {
        title: 'Tableau de bord',
        href: dashboard(),
        icon: LayoutDashboard,
    },
];

const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <nav
        class="flex w-nav-collapsed shrink-0 flex-col gap-px overflow-auto border-r bg-card px-2.5 py-3.5 xl:w-nav"
        aria-label="Navigation principale"
    >
        <Link
            :href="dashboard()"
            class="flex justify-center px-2 pt-0.5 pb-4 xl:justify-start [&_[data-slot=wordmark]]:hidden xl:[&_[data-slot=wordmark]]:block"
        >
            <AppLogo />
        </Link>

        <Link
            v-for="item in items"
            :key="item.title"
            :href="item.href"
            :title="item.title"
            :aria-current="isCurrentUrl(item.href) ? 'page' : undefined"
            class="flex items-center justify-center gap-2.5 rounded-lg px-2.5 py-[7px] text-foreground hover:bg-accent xl:justify-start"
            :class="{ 'bg-primary-soft font-semibold hover:bg-primary-soft': isCurrentUrl(item.href) }"
        >
            <component
                :is="item.icon"
                class="size-4 shrink-0"
                :stroke-width="1.75"
            />
            <span class="hidden xl:inline">{{ item.title }}</span>
        </Link>

        <div class="mt-auto border-t px-1.5 pt-2.5">
            <NavUser />
        </div>
    </nav>
</template>
