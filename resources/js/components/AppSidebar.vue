<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bot, LayoutDashboard, Users } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavUser from '@/components/NavUser.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { dashboard } from '@/routes';
import { index as adminBots } from '@/routes/admin/bots';
import { index as adminUsers } from '@/routes/admin/users';
import type { NavItem } from '@/types';
import { Permission } from '@/types/enums.generated';

// Les entrées s'ajoutent avec les stories suivantes. Une entrée portant une
// permission n'est rendue que si le serveur l'a accordée (R17, E01-REQ-21).
const items: NavItem[] = [
    {
        title: 'Tableau de bord',
        href: dashboard(),
        icon: LayoutDashboard,
    },
];

const adminItems: NavItem[] = [
    {
        title: 'Équipes et utilisateurs',
        href: adminUsers(),
        icon: Users,
        permission: Permission.UsersManage,
    },
    {
        title: 'Bots Telegram',
        href: adminBots(),
        icon: Bot,
        permission: Permission.BotsManage,
    },
];

const page = usePage();
const permissions = computed(() => page.props.auth.permissions);

function isAllowed(item: NavItem): boolean {
    return item.permission === undefined || permissions.value.includes(item.permission);
}

const visibleItems = computed(() => items.filter(isAllowed));
const visibleAdminItems = computed(() => adminItems.filter(isAllowed));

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
            v-for="item in visibleItems"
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

        <section
            v-if="visibleAdminItems.length > 0"
            class="mt-3 flex flex-col gap-px"
            aria-labelledby="nav-administration"
            data-test="nav-administration"
        >
            <h2
                id="nav-administration"
                class="hidden px-2.5 pt-1 pb-1 text-[11px] leading-tight font-semibold tracking-[0.06em] text-muted-foreground uppercase xl:block"
            >
                Administration
            </h2>
            <Link
                v-for="item in visibleAdminItems"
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
        </section>

        <div class="mt-auto border-t px-1.5 pt-2.5">
            <NavUser />
        </div>
    </nav>
</template>
