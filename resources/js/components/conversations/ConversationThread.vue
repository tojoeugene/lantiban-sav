<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { PanelRight } from '@lucide/vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import MessageBubble from '@/components/conversations/MessageBubble.vue';
import PriorityIndicator from '@/components/conversations/PriorityIndicator.vue';
import StatusPill from '@/components/conversations/StatusPill.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import { groupByDay } from '@/lib/thread';
import type { ConversationDetail, ConversationThreadData } from '@/types';
import { ConversationKindLabels } from '@/types/enums.generated';

// Fil d'une conversation, du plus ancien au plus récent. Pas de composeur :
// il arrive avec la story 3.2.
const props = defineProps<{
    conversation: ConversationDetail;
    thread: ConversationThreadData;
    contextOpen: boolean;
}>();

const emit = defineEmits<{
    'toggle-context': [];
}>();

const page = usePage();
const stream = ref<HTMLElement | null>(null);
const loadingPrevious = ref(false);

const days = computed(() =>
    groupByDay(props.thread.messages, page.props.app.displayTimezone),
);

function scrollToBottom(): void {
    const element = stream.value;

    if (element) {
        element.scrollTop = element.scrollHeight;
    }
}

// Défilement en bas à l'ouverture d'une conversation, pas au chargement
// des messages précédents.
onMounted(scrollToBottom);
watch(
    () => props.conversation.id,
    () => void nextTick(scrollToBottom),
);

// « Afficher les messages précédents » : recharge le seul fil avec un bloc de
// plus et garde la position de lecture (Q43).
function showPrevious(): void {
    const element = stream.value;
    const heightBefore = element?.scrollHeight ?? 0;
    const topBefore = element?.scrollTop ?? 0;

    router.reload({
        data: { fil: props.thread.blocks + 1 },
        only: ['thread'],
        onStart: () => {
            loadingPrevious.value = true;
        },
        onFinish: () => {
            loadingPrevious.value = false;
        },
        onSuccess: () => {
            void nextTick(() => {
                if (element) {
                    element.scrollTop =
                        element.scrollHeight - heightBefore + topBefore;
                }
            });
        },
    });
}

function initials(title: string): string {
    return getInitials(title.replace(/^[@#\s]+/u, ''));
}
</script>

<template>
    <section
        class="flex min-w-0 flex-1 flex-col bg-background"
        aria-label="Conversation"
        data-test="conversation-thread"
    >
        <header class="flex flex-col gap-2 border-b bg-card px-4 py-3">
            <div class="flex items-center gap-3">
                <Avatar class="size-9">
                    <AvatarFallback class="bg-muted text-xs font-semibold">
                        {{ initials(conversation.title) }}
                    </AvatarFallback>
                </Avatar>
                <div class="min-w-0 flex-1">
                    <h2
                        class="truncate text-[15px] leading-tight font-semibold"
                        data-test="thread-title"
                    >
                        {{ conversation.title }}
                        <span
                            v-if="conversation.topic"
                            class="font-medium text-muted-foreground"
                            data-test="thread-topic"
                        >
                            {{ conversation.topic }}
                        </span>
                    </h2>
                    <p
                        class="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground"
                    >
                        <span class="rounded-sm border px-1.5 leading-4">
                            {{ ConversationKindLabels[conversation.kind] }}
                        </span>
                        <span v-if="conversation.bot.username">
                            via <b>@{{ conversation.bot.username }}</b>
                        </span>
                        <span v-else>via <b>{{ conversation.bot.name }}</b></span>
                        <span
                            v-if="conversation.readOnly"
                            class="rounded-sm bg-muted px-1.5 font-medium text-foreground"
                            data-test="read-only"
                        >
                            Lecture seule
                        </span>
                    </p>
                </div>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    title="Panneau de contexte ( ] )"
                    aria-label="Panneau de contexte"
                    :aria-pressed="contextOpen"
                    data-test="toggle-context"
                    @click="emit('toggle-context')"
                >
                    <PanelRight :stroke-width="1.75" />
                </Button>
            </div>
            <div
                class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
            >
                <StatusPill :status="conversation.status" />
                <PriorityIndicator :priority="conversation.priority" />
                <span v-if="conversation.team">
                    · Équipe <b>{{ conversation.team.name }}</b>
                </span>
                <span v-if="conversation.assignee">
                    · Agent <b>{{ conversation.assignee.name }}</b>
                </span>
                <span v-else class="font-medium text-warning">
                    · Non affectée
                </span>
            </div>
        </header>

        <div
            ref="stream"
            class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto px-4 py-4"
            aria-live="polite"
            data-test="thread-stream"
        >
            <Button
                v-if="thread.hasPrevious"
                type="button"
                variant="outline"
                size="sm"
                class="self-center"
                :disabled="loadingPrevious"
                data-test="show-previous"
                @click="showPrevious"
            >
                Afficher les messages précédents
            </Button>

            <p
                v-if="thread.messages.length === 0"
                class="m-auto text-muted-foreground"
            >
                Aucun message dans cette conversation.
            </p>

            <template v-for="day in days" :key="day.key">
                <div class="flex justify-center" data-test="day-separator">
                    <span
                        class="rounded-full bg-muted px-3 py-0.5 text-xs text-muted-foreground"
                    >
                        {{ day.label }}
                    </span>
                </div>
                <MessageBubble
                    v-for="message in day.messages"
                    :key="message.id"
                    :message="message"
                    :time-zone="page.props.app.displayTimezone"
                />
            </template>
        </div>
    </section>
</template>
