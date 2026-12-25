<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { Lock } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import MentionedText from '@/components/mentions/MentionedText.vue';
import MentionTextarea from '@/components/mentions/MentionTextarea.vue';
import { Button } from '@/components/ui/button';
import { formatFull, formatRelative } from '@/lib/dates';
import {
    describedByErrors,
    mentionsToSend,
    trimLikeServer,
} from '@/lib/mentions';
import type { DraftMention, Mentionable } from '@/lib/mentions';
import { TICKET_COMMENT_COPY as copy } from '@/lib/tickets';
import { store } from '@/routes/tickets/comments';
import type { TicketComment } from '@/types';

// « Commentaires internes » du ticket (F09, R32, Q58) : vus de l'équipe,
// jamais envoyés sur Telegram. Le texte est affiché tel quel (interpolation,
// retours à la ligne gardés), les mentions « @ » en gras ; ni modification ni
// suppression en V1.
const props = defineProps<{
    ticketId: number;
    comments: TicketComment[];
    canComment: boolean;
    // Collègues du menu « @ » ; absents tant qu'il n'a pas été ouvert.
    mentionables?: Mentionable[];
}>();

const page = usePage();
const form = useForm<{ body: string; mentions: DraftMention[] }>({
    body: '',
    mentions: [],
});
// Le serveur refuse un fichier sous la clé `file` ; le composeur n'en envoie jamais.
const fileError = computed(
    () => (form.errors as Record<string, string | undefined>).file,
);
const describedBy = computed(() =>
    describedByErrors([
        ['comment-body-error', form.errors.body],
        ['comment-mentions-error', form.errors.mentions],
        ['comment-file-error', fileError.value],
    ]),
);

function submit(): void {
    if (form.processing) {
        return;
    }

    form.transform((data) => ({
        body: trimLikeServer(data.body),
        mentions: mentionsToSend(data.body, data.mentions).map(
            ({ id, offset, length }) => ({ user_id: id, offset, length }),
        ),
    })).post(store(props.ticketId).url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <section class="rounded-lg border bg-card" aria-labelledby="comments">
        <div class="flex flex-wrap items-baseline gap-x-2 border-b px-4 py-3">
            <h2 id="comments" class="text-base leading-tight font-semibold">
                {{ copy.title }}
            </h2>
            <span class="text-xs text-muted-foreground">{{ copy.subtitle }}</span>
        </div>

        <ol
            v-if="comments.length > 0"
            class="flex flex-col gap-2 px-4 py-3"
            data-test="ticket-comments"
        >
            <li
                v-for="comment in comments"
                :key="comment.id"
                class="rounded-lg border border-note-border bg-note px-3 py-2 text-note-foreground"
                data-test="ticket-comment"
            >
                <p class="flex flex-wrap items-baseline gap-x-1.5">
                    <b>{{ comment.author }}</b>
                    <time
                        :datetime="comment.at"
                        :title="formatFull(comment.at, page.props.app.displayTimezone)"
                        class="text-xs"
                    >
                        {{ formatRelative(comment.at, page.props.app.displayTimezone) }}
                    </time>
                </p>
                <p class="whitespace-pre-wrap">
                    <MentionedText
                        :text="comment.body"
                        :mentions="comment.mentions"
                    />
                </p>
            </li>
        </ol>
        <p
            v-else
            class="px-4 py-3 text-muted-foreground"
            data-test="ticket-comments-empty"
        >
            {{ copy.empty }}
        </p>

        <form
            v-if="canComment"
            class="flex flex-col gap-2 border-t px-4 py-3"
            @submit.prevent="submit"
        >
            <MentionTextarea
                v-model="form.body"
                v-model:mentions="form.mentions"
                :mentionables="mentionables"
                rows="3"
                class="border-note-border bg-note text-note-foreground placeholder:text-note-foreground/70"
                :aria-label="copy.label"
                :placeholder="copy.placeholder"
                :aria-invalid="describedBy ? true : undefined"
                :aria-describedby="describedBy"
                data-test="comment-input"
                @keydown.ctrl.enter.prevent="submit"
                @keydown.meta.enter.prevent="submit"
            />
            <InputError id="comment-body-error" :message="form.errors.body" />
            <InputError
                id="comment-mentions-error"
                :message="form.errors.mentions"
            />
            <InputError id="comment-file-error" :message="fileError" />

            <div class="flex items-center justify-end gap-3">
                <span class="text-xs text-muted-foreground">{{ copy.help }}</span>
                <Button type="submit" :disabled="form.processing" data-test="comment-send">
                    <Lock :stroke-width="1.75" />
                    {{ copy.submit }}
                </Button>
            </div>
        </form>
    </section>
</template>
