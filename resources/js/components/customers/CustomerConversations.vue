<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import StatusPill from '@/components/conversations/StatusPill.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { getInitials } from '@/composables/useInitials';
import { formatFull, formatRelative } from '@/lib/dates';
import { show } from '@/routes/conversations';
import type { RelatedConversation } from '@/types';
import { ConversationKindLabels } from '@/types/enums.generated';

// Conversations liées d'une fiche client ou d'un participant (Q54 §4) : nul
// quand l'utilisateur n'a pas la permission de voir les conversations.
defineProps<{
    conversations: RelatedConversation[] | null;
}>();

const page = usePage();

function initials(title: string): string {
    return getInitials(title.replace(/^[@#\s]+/u, ''));
}
</script>

<template>
    <p
        v-if="conversations === null"
        class="px-4 py-3 text-muted-foreground"
        data-test="conversations-forbidden"
    >
        Votre rôle n'a pas accès aux conversations.
    </p>
    <p
        v-else-if="conversations.length === 0"
        class="px-4 py-3 text-muted-foreground"
        data-test="conversations-empty"
    >
        Aucune conversation dans votre périmètre.
    </p>
    <ul v-else data-test="related-conversations">
        <li
            v-for="conversation in conversations"
            :key="conversation.id"
            class="border-b last:border-b-0"
        >
            <Link
                :href="show(conversation.id)"
                class="flex items-center gap-3 px-4 py-2.5 hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                data-test="related-conversation"
            >
                <Avatar class="size-8 shrink-0">
                    <AvatarFallback class="bg-muted text-xs font-semibold">
                        {{ initials(conversation.title) }}
                    </AvatarFallback>
                </Avatar>
                <span class="min-w-0 flex-1">
                    <span class="flex items-center gap-2">
                        <span class="truncate font-semibold">
                            {{ conversation.title }}
                        </span>
                        <span
                            v-if="conversation.topic"
                            class="truncate text-muted-foreground"
                        >
                            {{ conversation.topic }}
                        </span>
                        <span
                            class="shrink-0 rounded-sm border px-1.5 text-[11px] leading-4 text-muted-foreground"
                        >
                            {{ ConversationKindLabels[conversation.kind] }}
                        </span>
                    </span>
                    <span
                        class="flex flex-wrap items-center gap-x-2 gap-y-1 pt-0.5 text-xs text-muted-foreground"
                    >
                        <StatusPill :status="conversation.status" />
                        <span v-if="conversation.team">
                            {{ conversation.team.name }}
                        </span>
                        <span v-if="conversation.assignee">
                            · {{ conversation.assignee.name }}
                        </span>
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
                    class="shrink-0 text-xs text-muted-foreground"
                >
                    {{
                        formatRelative(
                            conversation.lastMessageAt,
                            page.props.app.displayTimezone,
                        )
                    }}
                </time>
            </Link>
        </li>
    </ul>
</template>
