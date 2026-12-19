<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AttachmentCard from '@/components/conversations/AttachmentCard.vue';
import { formatFull } from '@/lib/dates';
import type { ThreadMessage } from '@/types';
import { MessageTypeLabels } from '@/types/enums.generated';

// Messages liés d'un ticket (Q56 §8), du plus ancien au plus récent : auteur,
// date, texte sinon le type, fichiers. Aucun message cité, aucune note.
defineProps<{
    messages: ThreadMessage[];
}>();

const page = usePage();
</script>

<template>
    <p v-if="messages.length === 0" class="px-4 py-3 text-muted-foreground" data-test="no-linked-message">
        Aucun message lié.
    </p>
    <ul v-else class="flex flex-col divide-y" data-test="linked-messages">
        <li
            v-for="message in messages"
            :key="message.id"
            class="flex flex-col gap-1 px-4 py-3"
            data-test="linked-message"
        >
            <span class="flex flex-wrap items-baseline gap-x-2 text-xs">
                <b class="text-sm">{{ message.author }}</b>
                <time
                    :datetime="message.sentAt"
                    class="text-muted-foreground"
                >
                    {{ formatFull(message.sentAt, page.props.app.displayTimezone) }}
                </time>
            </span>
            <AttachmentCard
                v-for="attachment in message.attachments"
                :key="attachment.id"
                :attachment="attachment"
                :type-label="MessageTypeLabels[message.type]"
            />
            <p v-if="message.content" class="break-words whitespace-pre-wrap">
                {{ message.content }}
            </p>
            <p v-else-if="message.notice" class="italic text-muted-foreground">
                {{ message.notice }}
            </p>
        </li>
    </ul>
</template>
