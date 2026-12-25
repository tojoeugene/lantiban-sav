<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { Lock, Paperclip, Send, X } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import CannedResponseMenu from '@/components/conversations/CannedResponseMenu.vue';
import InputError from '@/components/InputError.vue';
import MentionTextarea from '@/components/mentions/MentionTextarea.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import {
    attachmentLimitLabel,
    attachmentSizeError,
    formatFileSize,
} from '@/lib/attachments';
import { CANNED_COPY, insertAt } from '@/lib/cannedResponses';
import {
    composerAllowsAttachment,
    composerCopy,
    composerModes,
    nextComposerMode,
} from '@/lib/composer';
import type { ComposerMode } from '@/lib/composer';
import {
    describedByErrors,
    mentionsToSend,
    participantCountAnnouncement,
    trimLikeServer,
} from '@/lib/mentions';
import type { DraftMention, Mentionable } from '@/lib/mentions';
import { store as storeNote } from '@/routes/conversations/notes';
import { store } from '@/routes/conversations/replies';
import type { AttachmentRules, CannedResponse, ThreadMessage } from '@/types';
import { ConversationKind, Permission } from '@/types/enums.generated';

// Composeur (F07, F08) : « Répondre sur Telegram » et « Note interne ». Chaque
// onglet garde son propre brouillon ; le texte reste dans le champ tant que
// l'enregistrement échoue, le fichier joint aussi (Q48 §10). La citation vient
// du fil ; citation et fichier ne concernent que la réponse. Les mentions « @ »
// visent les collègues dans la note (Q64), les participants dans la réponse à un
// groupe (Q65) : chaque onglet a sa liste. Une réponse prédéfinie ne fait que
// s'ajouter au brouillon de la réponse (F16, Q67).
const props = defineProps<{
    conversation: { id: number; title: string; kind: ConversationKind };
    quote: ThreadMessage | null;
    can: { reply: boolean; addNote: boolean };
    attachmentRules?: AttachmentRules;
    // Collègues du menu « @ » ; absents tant qu'il n'a pas été ouvert.
    mentionables?: Mentionable[];
    // Participants du menu « @ » d'une réponse ; même règle.
    groupMembers?: Mentionable[];
    // Réponses prédéfinies ; même règle.
    cannedResponses?: CannedResponse[];
}>();

const emit = defineEmits<{
    sent: [];
    'clear-quote': [];
}>();

const page = usePage();
const canUseCanned = computed(() =>
    page.props.auth.permissions.includes(Permission.CannedResponsesUse),
);

const modes = computed(() => composerModes(props.can));
const mode = ref<ComposerMode>(modes.value[0] ?? 'reply');

const replyForm = useForm<{
    content: string;
    reply_to: number | null;
    file: File | null;
    mentions: DraftMention[];
}>({
    content: '',
    reply_to: null,
    file: null,
    mentions: [],
});
const noteForm = useForm<{ content: string; mentions: DraftMention[] }>({
    content: '',
    mentions: [],
});
// Le serveur refuse un fichier sous la clé `file` ; la note n'en envoie jamais.
const noteFileError = computed(
    () => (noteForm.errors as Record<string, string | undefined>).file,
);
const noteDescribedBy = computed(() =>
    describedByErrors([
        ['note-content-error', noteForm.errors.content],
        ['note-mentions-error', noteForm.errors.mentions],
        ['note-file-error', noteFileError.value],
    ]),
);

const replyDescribedBy = computed(() =>
    describedByErrors([
        ['reply-content-error', replyForm.errors.content],
        ['reply-mentions-error', replyForm.errors.mentions],
    ]),
);

// Pas de menu « @ » en discussion privée : le champ reste un simple texte.
const inGroup = computed(
    () => props.conversation.kind !== ConversationKind.Private,
);

const replyField = ref<InstanceType<typeof Textarea> | null>(null);
const replyMentionField = ref<InstanceType<typeof MentionTextarea> | null>(
    null,
);
const fileInput = ref<HTMLInputElement | null>(null);
const attachButton = ref<InstanceType<typeof Button> | null>(null);
// Refus local, dès la sélection : le fichier n'est pas gardé.
const fileError = ref<string | null>(null);
const noteField = ref<InstanceType<typeof MentionTextarea> | null>(null);

const copy = computed(() => composerCopy(mode.value, props.conversation.title));
const isNote = computed(() => mode.value === 'note');
const processing = computed(() =>
    isNote.value ? noteForm.processing : replyForm.processing,
);

const quoteExcerpt = computed(
    () => props.quote?.content ?? props.quote?.notice ?? '',
);

const tabIcons = { reply: Send, note: Lock } as const;

const canAttach = computed(
    () =>
        composerAllowsAttachment(mode.value) &&
        props.attachmentRules !== undefined,
);

function chooseFile(): void {
    fileInput.value?.click();
}

function onFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;

    // Le même fichier doit pouvoir être rechoisi après l'avoir retiré.
    input.value = '';

    if (file === null || props.attachmentRules === undefined) {
        return;
    }

    const error = attachmentSizeError(file.size, props.attachmentRules.maxSizeMb);

    fileError.value = error;
    replyForm.clearErrors('file');
    replyForm.file = error === null ? file : null;
}

function removeFile(): void {
    replyForm.file = null;
    fileError.value = null;
    replyForm.clearErrors('file');
    // Le bouton retiré emportait le focus : on le rend à « Joindre ».
    void nextTick(() => attachButton.value?.$el?.focus());
}

// Au curseur, sans effacer la saisie ni rien envoyer ; le champ reprend le focus.
function insertCanned(content: string): void {
    if (inGroup.value) {
        replyMentionField.value?.insertText(content);
    } else {
        const field = replyField.value?.$el as HTMLTextAreaElement | undefined;

        if (field === undefined) {
            return;
        }

        const next = insertAt(replyForm.content, field.selectionEnd, content);

        replyForm.content = next.text;
        void nextTick(() => {
            field.focus();
            field.setSelectionRange(next.caret, next.caret);
        });
    }

    toast.success(CANNED_COPY.inserted);
}

// Citer un message ramène à la réponse.
watch(
    () => props.quote,
    (quote) => {
        if (quote && modes.value.includes('reply')) {
            mode.value = 'reply';
        }
    },
);

function submitReply(): void {
    if (replyForm.processing) {
        return;
    }

    replyForm
        .transform(({ content, file, mentions }) => {
            const sent = mentionsToSend(content, mentions).map(
                ({ id, offset, length }) => ({
                    participant_id: id,
                    offset,
                    length,
                }),
            );
            const data = {
                content,
                reply_to: props.quote?.id ?? null,
                file,
            };

            // Sans mention, la requête reste celle d'avant.
            return sent.length === 0
                ? data
                : { ...data, content: trimLikeServer(content), mentions: sent };
        })
        .post(store(props.conversation.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                replyForm.reset();
                fileError.value = null;
                emit('clear-quote');
                emit('sent');
            },
        });
}

function submitNote(): void {
    if (noteForm.processing) {
        return;
    }

    noteForm
        .transform((data) => ({
            content: trimLikeServer(data.content),
            mentions: mentionsToSend(data.content, data.mentions).map(
                ({ id, offset, length }) => ({ user_id: id, offset, length }),
            ),
        }))
        .post(storeNote(props.conversation.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                noteForm.reset();
                emit('sent');
            },
        });
}

function submit(): void {
    if (isNote.value) {
        submitNote();
    } else {
        submitReply();
    }
}

// Flèches, Début et Fin déplacent la sélection et le focus entre les onglets.
function onTabKeydown(event: KeyboardEvent): void {
    const next = nextComposerMode(modes.value, mode.value, event.key);

    if (next === null) {
        return;
    }

    event.preventDefault();
    mode.value = next;
    void nextTick(() =>
        document.getElementById(`composer-tab-${next}`)?.focus(),
    );
}

function focus(target?: ComposerMode): void {
    if (target && modes.value.includes(target)) {
        mode.value = target;
    }

    void nextTick(() => {
        if (isNote.value) {
            noteField.value?.focus();
        } else if (inGroup.value) {
            replyMentionField.value?.focus();
        } else {
            (replyField.value?.$el as HTMLTextAreaElement | undefined)?.focus();
        }
    });
}

defineExpose({ focus });
</script>

<template>
    <form
        class="flex flex-col gap-2 border-t bg-card px-4 py-3"
        novalidate
        data-test="reply-composer"
        :data-mode="mode"
        @submit.prevent="submit"
    >
        <div class="flex gap-1" role="tablist" aria-label="Type de message">
            <button
                v-for="tab in modes"
                :id="`composer-tab-${tab}`"
                :key="tab"
                type="button"
                role="tab"
                :aria-selected="mode === tab"
                :aria-controls="`composer-panel-${tab}`"
                :tabindex="mode === tab ? 0 : -1"
                class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-[13px] font-semibold"
                :class="
                    mode === tab
                        ? tab === 'note'
                            ? 'border-note-border bg-note text-note-foreground'
                            : 'bg-background'
                        : 'border-transparent text-muted-foreground hover:bg-muted'
                "
                :data-test="`composer-tab-${tab}`"
                @click="mode = tab"
                @keydown="onTabKeydown"
            >
                <component
                    :is="tabIcons[tab]"
                    class="size-3.5"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
                {{ composerCopy(tab, conversation.title).tab }}
            </button>
        </div>

        <div
            v-if="can.reply"
            v-show="mode === 'reply'"
            id="composer-panel-reply"
            role="tabpanel"
            aria-labelledby="composer-tab-reply"
            class="flex flex-col gap-2"
        >
            <div
                v-if="quote"
                class="flex items-center gap-2 rounded-sm border-l-2 border-primary bg-muted/60 px-2 py-1 text-xs"
                data-test="composer-quote"
            >
                <p class="min-w-0 flex-1 truncate">
                    <b>{{ quote.author }}</b>
                    <span class="text-muted-foreground">
                        · {{ quoteExcerpt }}
                    </span>
                </p>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    class="size-6"
                    aria-label="Annuler la citation"
                    title="Annuler la citation"
                    data-test="cancel-quote"
                    @click="emit('clear-quote')"
                >
                    <X :stroke-width="1.75" />
                </Button>
            </div>
            <InputError :message="replyForm.errors.reply_to" />

            <MentionTextarea
                v-if="inGroup"
                ref="replyMentionField"
                v-model="replyForm.content"
                v-model:mentions="replyForm.mentions"
                :mentionables="groupMembers"
                reload="groupMembers"
                title="Participants"
                :announce="participantCountAnnouncement"
                rows="3"
                :aria-label="composerCopy('reply', conversation.title).ariaLabel"
                :placeholder="
                    composerCopy('reply', conversation.title).placeholder
                "
                :aria-invalid="replyDescribedBy ? true : undefined"
                :aria-describedby="replyDescribedBy"
                data-test="reply-input"
                @keydown.ctrl.enter.prevent="submitReply"
                @keydown.meta.enter.prevent="submitReply"
            />
            <Textarea
                v-else
                ref="replyField"
                v-model="replyForm.content"
                rows="3"
                :aria-label="composerCopy('reply', conversation.title).ariaLabel"
                :placeholder="
                    composerCopy('reply', conversation.title).placeholder
                "
                :aria-invalid="replyDescribedBy ? true : undefined"
                :aria-describedby="replyDescribedBy"
                data-test="reply-input"
                @keydown.ctrl.enter.prevent="submitReply"
                @keydown.meta.enter.prevent="submitReply"
            />
            <InputError
                id="reply-content-error"
                :message="replyForm.errors.content"
            />
            <InputError
                id="reply-mentions-error"
                :message="replyForm.errors.mentions"
            />

            <div v-if="canAttach && attachmentRules" class="flex flex-col gap-1.5">
                <input
                    ref="fileInput"
                    type="file"
                    class="sr-only"
                    tabindex="-1"
                    aria-hidden="true"
                    :accept="attachmentRules.accept"
                    data-test="reply-file-input"
                    @change="onFileChange"
                />
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        ref="attachButton"
                        type="button"
                        variant="outline"
                        size="sm"
                        data-test="attach-file"
                        @click="chooseFile"
                    >
                        <Paperclip :stroke-width="1.75" />
                        Joindre
                    </Button>
                    <span class="text-xs text-muted-foreground">
                        {{ attachmentLimitLabel(attachmentRules.maxSizeMb) }}
                    </span>
                    <CannedResponseMenu
                        v-if="mode === 'reply' && canUseCanned"
                        :responses="cannedResponses"
                        @choose="insertCanned"
                    />
                    <span
                        v-if="replyForm.file"
                        class="inline-flex min-w-0 items-center gap-1.5 rounded-md border bg-muted/60 py-0.5 pr-1 pl-2 text-xs"
                        data-test="composer-file"
                    >
                        <Paperclip
                            class="size-3.5 shrink-0"
                            :stroke-width="1.75"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 truncate font-medium">
                            {{ replyForm.file.name }}
                        </span>
                        <span class="shrink-0 text-muted-foreground">
                            {{ formatFileSize(replyForm.file.size) }}
                        </span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            class="size-6"
                            aria-label="Retirer le fichier"
                            title="Retirer le fichier"
                            data-test="remove-file"
                            @click="removeFile"
                        >
                            <X :stroke-width="1.75" />
                        </Button>
                    </span>
                </div>
                <InputError :message="fileError ?? replyForm.errors.file" />
            </div>
        </div>

        <div
            v-if="can.addNote"
            v-show="mode === 'note'"
            id="composer-panel-note"
            role="tabpanel"
            aria-labelledby="composer-tab-note"
            class="flex flex-col gap-2"
        >
            <MentionTextarea
                ref="noteField"
                v-model="noteForm.content"
                v-model:mentions="noteForm.mentions"
                :mentionables="mentionables"
                rows="3"
                class="border-note-border bg-note text-note-foreground placeholder:text-note-foreground/70"
                :aria-label="composerCopy('note', conversation.title).ariaLabel"
                :placeholder="
                    composerCopy('note', conversation.title).placeholder
                "
                :aria-invalid="noteDescribedBy ? true : undefined"
                :aria-describedby="noteDescribedBy"
                data-test="note-input"
                @keydown.ctrl.enter.prevent="submitNote"
                @keydown.meta.enter.prevent="submitNote"
            />
            <InputError
                id="note-content-error"
                :message="noteForm.errors.content"
            />
            <InputError
                id="note-mentions-error"
                :message="noteForm.errors.mentions"
            />
            <InputError id="note-file-error" :message="noteFileError" />
        </div>

        <div class="flex items-center justify-end gap-3">
            <span class="text-xs text-muted-foreground">
                {{ copy.hint }}
            </span>
            <Button
                type="submit"
                :disabled="processing"
                :data-test="isNote ? 'note-send' : 'reply-send'"
            >
                <Lock v-if="isNote" :stroke-width="1.75" />
                <Send v-else :stroke-width="1.75" />
                {{ copy.submit }}
            </Button>
        </div>
    </form>
</template>
