<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Lock, Send, X } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { composerCopy, composerModes, nextComposerMode } from '@/lib/composer';
import type { ComposerMode } from '@/lib/composer';
import { store as storeNote } from '@/routes/conversations/notes';
import { store } from '@/routes/conversations/replies';
import type { ThreadMessage } from '@/types';

// Composeur (F07, F08) : « Répondre sur Telegram » et « Note interne ». Chaque
// onglet garde son propre brouillon ; le texte reste dans le champ tant que
// l'enregistrement échoue. La citation vient du fil et ne concerne que la
// réponse.
const props = defineProps<{
    conversation: { id: number; title: string };
    quote: ThreadMessage | null;
    can: { reply: boolean; addNote: boolean };
}>();

const emit = defineEmits<{
    sent: [];
    'clear-quote': [];
}>();

const modes = computed(() => composerModes(props.can));
const mode = ref<ComposerMode>(modes.value[0] ?? 'reply');

const replyForm = useForm<{ content: string; reply_to: number | null }>({
    content: '',
    reply_to: null,
});
const noteForm = useForm<{ content: string }>({ content: '' });

const replyField = ref<InstanceType<typeof Textarea> | null>(null);
const noteField = ref<InstanceType<typeof Textarea> | null>(null);

const copy = computed(() => composerCopy(mode.value, props.conversation.title));
const isNote = computed(() => mode.value === 'note');
const processing = computed(() =>
    isNote.value ? noteForm.processing : replyForm.processing,
);

const quoteExcerpt = computed(
    () => props.quote?.content ?? props.quote?.notice ?? '',
);

const tabIcons = { reply: Send, note: Lock } as const;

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
        .transform((data) => ({
            ...data,
            reply_to: props.quote?.id ?? null,
        }))
        .post(store(props.conversation.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                replyForm.reset();
                emit('clear-quote');
                emit('sent');
            },
        });
}

function submitNote(): void {
    if (noteForm.processing) {
        return;
    }

    noteForm.post(storeNote(props.conversation.id).url, {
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
        const field = isNote.value ? noteField.value : replyField.value;

        (field?.$el as HTMLTextAreaElement | undefined)?.focus();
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

            <Textarea
                ref="replyField"
                v-model="replyForm.content"
                rows="3"
                :aria-label="composerCopy('reply', conversation.title).ariaLabel"
                :placeholder="
                    composerCopy('reply', conversation.title).placeholder
                "
                :aria-invalid="replyForm.errors.content ? true : undefined"
                data-test="reply-input"
                @keydown.ctrl.enter.prevent="submitReply"
                @keydown.meta.enter.prevent="submitReply"
            />
            <InputError :message="replyForm.errors.content" />
        </div>

        <div
            v-if="can.addNote"
            v-show="mode === 'note'"
            id="composer-panel-note"
            role="tabpanel"
            aria-labelledby="composer-tab-note"
            class="flex flex-col gap-2"
        >
            <Textarea
                ref="noteField"
                v-model="noteForm.content"
                rows="3"
                class="border-note-border bg-note text-note-foreground placeholder:text-note-foreground/70"
                :aria-label="composerCopy('note', conversation.title).ariaLabel"
                :placeholder="
                    composerCopy('note', conversation.title).placeholder
                "
                :aria-invalid="noteForm.errors.content ? true : undefined"
                data-test="note-input"
                @keydown.ctrl.enter.prevent="submitNote"
                @keydown.meta.enter.prevent="submitNote"
            />
            <InputError :message="noteForm.errors.content" />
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
