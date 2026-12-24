<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { formatFull, formatRelative } from '@/lib/dates';
import { open } from '@/routes/notifications';
import type { NotificationItem } from '@/types';

// Ligne commune à la cloche et à la page (Q72). Sans élément accessible, elle
// ne s'ouvre pas : texte simple, sans lien.
const props = defineProps<{ notification: NotificationItem }>();

const emit = defineEmits<{ opened: [] }>();

const page = usePage();
const timeZone = computed(() => page.props.app.displayTimezone);
const openable = computed(() => props.notification.canOpen);
</script>

<template>
    <component
        :is="openable ? Link : 'div'"
        v-bind="
            openable
                ? {
                      href: open.url(notification.id),
                      method: 'post',
                      as: 'button',
                      // Un POST garde l'état par défaut : un brouillon suivrait
                      // vers l'élément ouvert (un autre ticket).
                      preserveState: false,
                      onSuccess: () => emit('opened'),
                  }
                : {}
        "
        class="flex w-full items-start gap-2 px-3 py-2 text-left"
        :class="{ 'cursor-pointer hover:bg-accent focus-visible:bg-accent': openable }"
        data-test="notification-row"
    >
        <span
            class="mt-1.5 size-2 shrink-0 rounded-full"
            :class="{ 'bg-signal': notification.unread }"
            aria-hidden="true"
        />
        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span
                class="break-words"
                :class="{ 'font-semibold': notification.unread }"
            >
                <span v-if="notification.unread" class="sr-only">
                    Non lue :
                </span>
                {{ notification.text }}
            </span>
            <span
                v-if="notification.detail"
                class="truncate text-xs text-muted-foreground"
            >
                {{ notification.detail }}
            </span>
            <time
                class="text-xs text-muted-foreground"
                :datetime="notification.at"
                :title="formatFull(notification.at, timeZone)"
            >
                {{ formatRelative(notification.at, timeZone) }}
            </time>
        </span>
    </component>
</template>
