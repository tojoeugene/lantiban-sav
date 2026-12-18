<script setup lang="ts">
import { Lock, Paperclip } from '@lucide/vue';
import { formatFull, formatTime } from '@/lib/dates';
import { cn } from '@/lib/utils';
import type { ThreadMessage } from '@/types';
import {
    AttachmentStatus,
    AttachmentStatusLabels,
    MessageDirection,
} from '@/types/enums.generated';

// Un message du fil : entrant à gauche, réponse à droite, note interne au
// centre en jaune (DESIGN.md). Les fichiers ne se téléchargent pas encore.
defineProps<{
    message: ThreadMessage;
    timeZone: string;
}>();
</script>

<template>
    <div
        :class="
            cn(
                'flex flex-col gap-1 border px-3 py-2',
                message.direction === MessageDirection.Incoming &&
                    'max-w-[70%] self-start rounded-xl rounded-tl-sm border-bubble-in-border bg-bubble-in',
                message.direction === MessageDirection.Outgoing &&
                    'max-w-[70%] self-end rounded-xl rounded-tr-sm border-bubble-out-border bg-bubble-out',
                message.direction === MessageDirection.Internal &&
                    'w-4/5 self-center rounded-lg border-note-border bg-note text-note-foreground',
            )
        "
        :data-direction="message.direction"
        data-test="message"
        :data-message-id="message.id"
    >
        <span
            v-if="message.direction === MessageDirection.Internal"
            class="flex items-center gap-1.5 text-xs font-semibold"
        >
            <Lock class="size-3.5" :stroke-width="1.75" aria-hidden="true" />
            Note interne · jamais envoyée au client
        </span>

        <span class="flex flex-wrap items-baseline gap-x-2 text-xs">
            <b class="text-sm" data-test="message-author">{{ message.author }}</b>
            <time
                :datetime="message.sentAt"
                :title="formatFull(message.sentAt, timeZone)"
                class="opacity-80"
            >
                {{ formatTime(message.sentAt, timeZone) }}
            </time>
            <span
                v-if="message.editedAt"
                class="opacity-80"
                :title="formatFull(message.editedAt, timeZone)"
            >
                modifié
            </span>
            <span
                v-if="message.direction === MessageDirection.Outgoing"
                class="opacity-80"
            >
                Réponse
            </span>
        </span>

        <div
            v-if="message.replyTo"
            class="rounded-sm border-l-2 border-primary bg-muted/60 px-2 py-1 text-xs text-foreground"
            data-test="message-quote"
        >
            <b>{{ message.replyTo.author }}</b>
            <p class="truncate text-muted-foreground">
                {{ message.replyTo.excerpt }}
            </p>
        </div>

        <p
            v-if="message.content"
            class="break-words whitespace-pre-wrap"
            data-test="message-content"
        >
            {{ message.content }}
        </p>
        <p
            v-else-if="message.notice"
            class="italic opacity-80"
            data-test="message-notice"
        >
            {{ message.notice }}
        </p>

        <div
            v-for="attachment in message.attachments"
            :key="attachment.id"
            class="flex items-center gap-2 rounded-lg border bg-card px-3 py-2 text-sm text-card-foreground"
            data-test="attachment-card"
        >
            <Paperclip
                class="size-4 shrink-0 text-muted-foreground"
                :stroke-width="1.75"
                aria-hidden="true"
            />
            <span class="min-w-0">
                <span class="block truncate font-medium">
                    {{ attachment.name ?? 'Fichier' }}
                </span>
                <span class="block text-xs text-muted-foreground">
                    {{
                        attachment.status === AttachmentStatus.Pending
                            ? 'Récupération du fichier…'
                            : AttachmentStatusLabels[attachment.status]
                    }}
                </span>
            </span>
        </div>
    </div>
</template>
