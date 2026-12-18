<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import type { InertiaLinkProps } from '@inertiajs/vue3';
import PriorityIndicator from '@/components/conversations/PriorityIndicator.vue';
import StatusPill from '@/components/conversations/StatusPill.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { getInitials } from '@/composables/useInitials';
import { formatFull, formatRelative } from '@/lib/dates';
import type { ConversationRow } from '@/types';
import { ConversationKindLabels } from '@/types/enums.generated';

defineProps<{
    conversation: ConversationRow;
    href: NonNullable<InertiaLinkProps['href']>;
    selected: boolean;
}>();

const page = usePage();

// « @andry », « # Livraisons » : les initiales viennent du premier mot lisible.
function initials(title: string): string {
    return getInitials(title.replace(/^[@#\s]+/u, ''));
}
</script>

<template>
    <Link
        :href="href"
        preserve-state
        preserve-scroll
        class="relative grid grid-cols-[2.25rem_1fr_auto] gap-x-3 gap-y-0.5 border-b border-l-[3px] border-l-transparent px-3 py-3 hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
        :class="{
            'border-l-primary bg-primary-soft hover:bg-primary-soft': selected,
        }"
        :aria-current="selected ? 'true' : undefined"
        data-test="conversation-row"
        :data-conversation-id="conversation.id"
    >
        <Avatar class="row-span-2 size-9 self-start">
            <AvatarFallback class="bg-muted text-xs font-semibold">
                {{ initials(conversation.title) }}
            </AvatarFallback>
        </Avatar>

        <span class="flex min-w-0 items-center gap-2">
            <span class="truncate font-semibold" data-test="row-title">
                {{ conversation.title }}
            </span>
            <span
                class="shrink-0 rounded-sm border px-1.5 text-[11px] leading-4 text-muted-foreground"
            >
                {{ ConversationKindLabels[conversation.kind] }}
            </span>
        </span>

        <time
            v-if="conversation.lastMessageAt"
            :datetime="conversation.lastMessageAt"
            :title="
                formatFull(
                    conversation.lastMessageAt,
                    page.props.app.displayTimezone,
                )
            "
            class="text-xs text-muted-foreground"
        >
            {{
                formatRelative(
                    conversation.lastMessageAt,
                    page.props.app.displayTimezone,
                )
            }}
        </time>
        <span v-else />

        <span class="col-span-1 flex min-w-0 items-center gap-2">
            <span
                class="truncate"
                :class="
                    conversation.unreadCount > 0
                        ? 'text-foreground'
                        : 'text-muted-foreground'
                "
                data-test="row-preview"
            >
                <span v-if="conversation.topic" class="font-medium">
                    {{ conversation.topic }}
                    <template v-if="conversation.lastMessage"> — </template>
                </span>
                {{ conversation.lastMessage?.preview }}
            </span>
        </span>

        <span
            v-if="conversation.unreadCount > 0"
            class="min-w-5 justify-self-end rounded-full bg-signal px-1.5 text-center text-xs leading-5 font-semibold text-signal-foreground"
            :aria-label="`${conversation.unreadCount} non lus`"
            data-test="unread-badge"
        >
            {{ conversation.unreadCount }}
        </span>
        <span v-else />

        <span
            class="col-span-2 col-start-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
        >
            <StatusPill :status="conversation.status" />
            <PriorityIndicator :priority="conversation.priority" />
            <span v-if="conversation.team">· {{ conversation.team.name }}</span>
            <span v-if="conversation.assignee">
                · {{ conversation.assignee.name }}
            </span>
            <span v-else class="font-medium text-warning">
                · Non affectée
            </span>
        </span>
    </Link>
</template>
