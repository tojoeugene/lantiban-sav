<script setup lang="ts">
import { Check, CircleAlert, Clock, Lock, Paperclip, Reply } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { INTERNAL_NOTE_LABEL } from '@/lib/composer';
import { formatFull, formatTime } from '@/lib/dates';
import { sendStatusView } from '@/lib/sendStatus';
import { cn } from '@/lib/utils';
import type { ThreadMessage } from '@/types';
import {
    AttachmentStatus,
    AttachmentStatusLabels,
    MessageDirection,
    SendStatus,
} from '@/types/enums.generated';

// Un message du fil : entrant à gauche, réponse à droite, note interne au
// centre en jaune (DESIGN.md). Les fichiers ne se téléchargent pas encore.
// Une réponse montre son statut d'envoi ; en échec, « Réessayer » et le motif.
const props = defineProps<{
    message: ThreadMessage;
    timeZone: string;
    canReply?: boolean;
    retrying?: boolean;
}>();

const emit = defineEmits<{
    retry: [];
    quote: [];
}>();

const statusView = computed(() =>
    props.message.sendStatus === null
        ? null
        : sendStatusView(props.message.sendStatus),
);
const failed = computed(() => props.message.sendStatus === SendStatus.Failed);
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
            {{ INTERNAL_NOTE_LABEL }}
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
            <span
                v-if="statusView && message.direction === MessageDirection.Outgoing"
                :class="
                    cn(
                        'inline-flex items-center gap-1',
                        statusView.tone === 'destructive' &&
                            'font-semibold text-destructive',
                        statusView.tone === 'success' && 'text-success',
                        statusView.tone === 'muted' && 'opacity-80',
                    )
                "
                data-test="send-status"
                :data-send-status="message.sendStatus"
            >
                <Clock
                    v-if="statusView.icon === 'clock'"
                    class="size-3.5"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
                <Check
                    v-else-if="statusView.icon === 'check'"
                    class="size-3.5"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
                <CircleAlert
                    v-else
                    class="size-3.5"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
                {{ statusView.label }}
                <template v-if="failed && canReply">
                    ·
                    <button
                        type="button"
                        class="font-semibold underline underline-offset-2 disabled:opacity-50"
                        :disabled="retrying"
                        data-test="retry-reply"
                        @click="emit('retry')"
                    >
                        Réessayer
                    </button>
                </template>
            </span>
            <Button
                v-if="canReply && message.quotable"
                type="button"
                variant="ghost"
                size="icon-sm"
                class="ml-auto size-6 opacity-60 hover:opacity-100 focus-visible:opacity-100"
                aria-label="Répondre à ce message"
                title="Répondre à ce message"
                data-test="quote-message"
                @click="emit('quote')"
            >
                <Reply :stroke-width="1.75" />
            </Button>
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
        <p
            v-if="message.sendError"
            class="text-xs text-destructive"
            data-test="send-error"
        >
            {{ message.sendError }}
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
