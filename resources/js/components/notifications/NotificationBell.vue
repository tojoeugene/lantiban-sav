<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import NotificationRow from '@/components/notifications/NotificationRow.vue';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Skeleton } from '@/components/ui/skeleton';
import { bellOpen, reloadProps } from '@/composables/useRealtime';
import { notificationProps } from '@/lib/notifications';
import { index, read_all as readAll } from '@/routes/notifications';

// Cloche de la navigation (F15, Q72) : point cyan sur chaque page, les dix
// dernières chargées à l'ouverture seulement.
const page = usePage();
const rows = computed(() => page.props.notificationBell);
const hasUnread = computed(() => page.props.navigation.hasUnreadNotifications);
const isCurrent = computed(() => page.component === 'notifications/Index');
const title = ref<HTMLElement | null>(null);

function load(): void {
    reloadProps(['notificationBell', 'navigation']);
}

watch(bellOpen, (isOpen) => {
    if (isOpen) {
        load();
    }
});

// Une visite complète de la même page retire la liste chargée à la demande.
watch(rows, (next) => {
    if (bellOpen.value && next === undefined) {
        load();
    }
});

watch(
    () => page.url,
    () => {
        bellOpen.value = false;
    },
);

onBeforeUnmount(() => {
    bellOpen.value = false;
});

function markAllRead(): void {
    router.post(
        readAll.url(),
        {},
        {
            only: notificationProps(page.component, bellOpen.value),
            preserveState: true,
            preserveScroll: true,
            // N'annule pas un envoi en cours sur la page.
            async: true,
            // Le bouton disparaît : le focus passe au titre, pas au document.
            onSuccess: () => void nextTick(() => title.value?.focus()),
        },
    );
}
</script>

<template>
    <Popover v-model:open="bellOpen">
        <PopoverTrigger as-child>
            <button
                type="button"
                title="Notifications"
                :aria-current="isCurrent ? 'page' : undefined"
                class="relative flex w-full cursor-pointer items-center justify-center gap-2.5 rounded-lg px-2.5 py-[7px] text-left text-foreground hover:bg-accent xl:justify-start"
                :class="{ 'bg-primary-soft font-semibold hover:bg-primary-soft': isCurrent }"
                data-test="notification-bell"
            >
                <Bell class="size-4 shrink-0" :stroke-width="1.75" aria-hidden="true" />
                <span class="sr-only xl:not-sr-only">Notifications</span>
                <span
                    v-if="hasUnread"
                    class="absolute top-1 right-2 size-2 rounded-full bg-signal xl:static xl:ml-auto"
                    data-test="notification-dot"
                >
                    <span class="sr-only">non lues</span>
                </span>
            </button>
        </PopoverTrigger>

        <PopoverContent
            side="right"
            align="start"
            class="flex max-h-[min(32rem,var(--reka-popover-content-available-height))] w-96 flex-col"
            aria-labelledby="notification-bell-title"
        >
            <div class="flex items-center gap-2 border-b px-3 py-2">
                <h2
                    id="notification-bell-title"
                    ref="title"
                    tabindex="-1"
                    class="text-sm font-semibold"
                >
                    Notifications
                </h2>
                <button
                    v-if="hasUnread"
                    type="button"
                    class="ml-auto cursor-pointer text-xs text-primary hover:underline"
                    data-test="bell-read-all"
                    @click="markAllRead"
                >
                    Tout marquer comme lu
                </button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto">
                <div
                    v-if="rows === undefined"
                    class="flex flex-col gap-2 p-3"
                    aria-busy="true"
                    data-test="bell-loading"
                >
                    <Skeleton class="h-9 w-full" />
                    <Skeleton class="h-9 w-full" />
                    <Skeleton class="h-9 w-full" />
                </div>
                <p
                    v-else-if="rows.length === 0"
                    class="px-3 py-4 text-center text-muted-foreground"
                    data-test="bell-empty"
                >
                    Aucune notification.
                </p>
                <ul v-else class="divide-y">
                    <li v-for="notification in rows" :key="notification.id">
                        <NotificationRow
                            :notification="notification"
                            @opened="bellOpen = false"
                        />
                    </li>
                </ul>
            </div>

            <div class="border-t px-3 py-2 text-xs">
                <Link
                    :href="index()"
                    class="text-primary hover:underline"
                    @click="bellOpen = false"
                >
                    Voir toutes les notifications
                </Link>
            </div>
        </PopoverContent>
    </Popover>
</template>
