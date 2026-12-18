<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Send, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/conversations/replies';
import type { ThreadMessage } from '@/types';

// Composeur de réponse (F07) : une seule tab pour l'instant, la note interne
// arrive avec la story 3.3. Le texte reste dans le champ tant que
// l'enregistrement échoue ; la citation vient du fil.
const props = defineProps<{
    conversation: { id: number; title: string };
    quote: ThreadMessage | null;
}>();

const emit = defineEmits<{
    sent: [];
    'clear-quote': [];
}>();

const form = useForm<{ content: string; reply_to: number | null }>({
    content: '',
    reply_to: null,
});
const field = ref<InstanceType<typeof Textarea> | null>(null);

const quoteExcerpt = computed(
    () => props.quote?.content ?? props.quote?.notice ?? '',
);

function submit(): void {
    if (form.processing) {
        return;
    }

    form.transform((data) => ({
        ...data,
        reply_to: props.quote?.id ?? null,
    })).post(store(props.conversation.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            emit('clear-quote');
            emit('sent');
        },
    });
}

function focus(): void {
    (field.value?.$el as HTMLTextAreaElement | undefined)?.focus();
}

defineExpose({ focus });
</script>

<template>
    <form
        class="flex flex-col gap-2 border-t bg-card px-4 py-3"
        novalidate
        data-test="reply-composer"
        @submit.prevent="submit"
    >
        <div class="flex gap-1" role="tablist" aria-label="Type de message">
            <button
                id="composer-tab-reply"
                type="button"
                role="tab"
                aria-selected="true"
                aria-controls="composer-panel-reply"
                class="inline-flex items-center gap-1.5 rounded-md border bg-background px-2.5 py-1 text-[13px] font-semibold"
            >
                <Send class="size-3.5" :stroke-width="1.75" aria-hidden="true" />
                Répondre sur Telegram
            </button>
        </div>

        <div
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
            <InputError :message="form.errors.reply_to" />

            <Textarea
                ref="field"
                v-model="form.content"
                rows="3"
                aria-label="Réponse"
                :placeholder="`Écrire une réponse à ${conversation.title}…`"
                :aria-invalid="form.errors.content ? true : undefined"
                data-test="reply-input"
                @keydown.ctrl.enter.prevent="submit"
                @keydown.meta.enter.prevent="submit"
            />
            <InputError :message="form.errors.content" />

            <div class="flex items-center justify-end gap-3">
                <span class="text-xs text-muted-foreground">
                    Ctrl + Entrée pour envoyer
                </span>
                <Button
                    type="submit"
                    :disabled="form.processing"
                    data-test="reply-send"
                >
                    <Send :stroke-width="1.75" />
                    Envoyer
                </Button>
            </div>
        </div>
    </form>
</template>
