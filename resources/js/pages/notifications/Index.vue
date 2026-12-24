<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import ConversationListPagination from '@/components/conversations/ConversationListPagination.vue';
import NotificationRow from '@/components/notifications/NotificationRow.vue';
import { Button } from '@/components/ui/button';
import { bellOpen } from '@/composables/useRealtime';
import { notificationProps } from '@/lib/notifications';
import { read_all as readAll } from '@/routes/notifications';
import type { NotificationList } from '@/types';

defineProps<{ notifications: NotificationList }>();

const page = usePage();
const hasUnread = computed(() => page.props.navigation.hasUnreadNotifications);
const heading = ref<HTMLElement | null>(null);

function markAllRead(): void {
    router.post(
        readAll.url(),
        {},
        {
            only: notificationProps(page.component, bellOpen.value),
            preserveState: true,
            preserveScroll: true,
            async: true,
            // Le bouton disparaît : le focus passe au titre, pas au document.
            onSuccess: () => void nextTick(() => heading.value?.focus()),
        },
    );
}
</script>

<template>
    <Head title="Notifications" />

    <div class="flex-1 overflow-y-auto px-6 pt-5 pb-8">
        <header class="mb-4 flex items-center gap-3">
            <h1
                ref="heading"
                tabindex="-1"
                class="text-[22px] leading-tight font-semibold tracking-[-0.01em]"
            >
                Notifications
            </h1>
            <div v-if="hasUnread" class="ml-auto">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    data-test="page-read-all"
                    @click="markAllRead"
                >
                    Tout marquer comme lu
                </Button>
            </div>
        </header>

        <div
            v-if="notifications.data.length === 0"
            class="rounded-lg border bg-card px-4 py-10 text-center text-muted-foreground"
            data-test="empty-notifications"
        >
            <p class="font-medium text-foreground">Aucune notification.</p>
        </div>

        <div v-else class="overflow-hidden rounded-lg border bg-card">
            <ul class="divide-y">
                <li v-for="notification in notifications.data" :key="notification.id">
                    <NotificationRow :notification="notification" />
                </li>
            </ul>
            <ConversationListPagination
                :pagination="notifications.pagination"
                label="Pagination des notifications"
            />
        </div>
    </div>
</template>
