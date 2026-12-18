<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Check, LogOut, Monitor, Moon, Sun } from '@lucide/vue';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/composables/useAppearance';
import { logout } from '@/routes';
import type { Appearance, User } from '@/types';

defineProps<{
    user: User;
}>();

const { appearance, updateAppearance } = useAppearance();

const themes: { value: Appearance; label: string; icon: typeof Sun }[] = [
    { value: 'light', label: 'Clair', icon: Sun },
    { value: 'dark', label: 'Sombre', icon: Moon },
    { value: 'system', label: 'Comme le système', icon: Monitor },
];

const handleLogout = () => {
    router.flushAll();
};
</script>

<template>
    <DropdownMenuLabel
        class="text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
    >
        Thème
    </DropdownMenuLabel>
    <DropdownMenuGroup>
        <DropdownMenuItem
            v-for="theme in themes"
            :key="theme.value"
            :data-test="`theme-${theme.value}`"
            @select="updateAppearance(theme.value)"
        >
            <component :is="theme.icon" :stroke-width="1.75" />
            {{ theme.label }}
            <Check
                v-if="appearance === theme.value"
                class="ml-auto"
                :stroke-width="1.75"
                aria-label="Thème actuel"
            />
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <Link
            class="block w-full cursor-pointer"
            :href="logout()"
            @click="handleLogout"
            as="button"
            data-test="logout-button"
        >
            <LogOut class="mr-2 inline size-4" :stroke-width="1.75" />
            Se déconnecter
        </Link>
    </DropdownMenuItem>
</template>
