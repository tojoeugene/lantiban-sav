<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { CircleAlert, ListChecks, PanelRight } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ConversationActions from '@/components/conversations/ConversationActions.vue';
import ConversationAssignment from '@/components/conversations/ConversationAssignment.vue';
import MessageBubble from '@/components/conversations/MessageBubble.vue';
import PriorityIndicator from '@/components/conversations/PriorityIndicator.vue';
import ReplyComposer from '@/components/conversations/ReplyComposer.vue';
import SelectionBar from '@/components/conversations/SelectionBar.vue';
import StatusPill from '@/components/conversations/StatusPill.vue';
import ElementTags from '@/components/tags/ElementTags.vue';
import AddToTicketDialog from '@/components/tickets/AddToTicketDialog.vue';
import NewTicketDialog from '@/components/tickets/NewTicketDialog.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import { failedReplyCount, failureBannerText, showFailureBanner } from '@/lib/sendStatus';
import type { ComposerMode } from '@/lib/composer';
import type { Mentionable } from '@/lib/mentions';
import {
    inThreadOrder,
    isSelectable,
    keepPresent,
    MAX_SELECTION,
    toggleSelected,
} from '@/lib/selection';
import {
    countAnnounceable,
    groupByDay,
    isNearBottom,
    newMessagesAnnouncement,
    unseenMessages,
} from '@/lib/thread';
import { retry } from '@/routes/conversations/replies';
import type {
    AttachmentRules,
    CannedResponse,
    ConversationDetail,
    ConversationThreadData,
    ConversationTicketList,
    CustomerOption,
    Tag,
    ThreadMessage,
    TicketTeamOption,
} from '@/types';
import { ConversationKindLabels } from '@/types/enums.generated';

// Fil d'une conversation, du plus ancien au plus récent, avec le composeur
// (réponse et note interne) pour qui peut répondre ou noter (F07, F08). Les
// nouveaux messages et les statuts d'envoi arrivent par rechargement partiel
// du temps réel (Q49) : le fil ne bouge pas si le lecteur remonte l'historique.
const props = defineProps<{
    conversation: ConversationDetail;
    thread: ConversationThreadData;
    attachmentRules?: AttachmentRules;
    contextOpen: boolean;
    conversationTickets?: ConversationTicketList;
    teamOptions?: TicketTeamOption[];
    assignmentTeams?: TicketTeamOption[];
    customerOptions?: CustomerOption[];
    mentionables?: Mentionable[];
    groupMembers?: Mentionable[];
    cannedResponses?: CannedResponse[];
    tags?: Tag[];
}>();

const emit = defineEmits<{
    'toggle-context': [];
}>();

const page = usePage();
const stream = ref<HTMLElement | null>(null);
const loadingPrevious = ref(false);
const composer = ref<InstanceType<typeof ReplyComposer> | null>(null);
const quoted = ref<ThreadMessage | null>(null);
const retryingId = ref<number | null>(null);
const heading = ref<HTMLElement | null>(null);
const assignment = ref<InstanceType<typeof ConversationAssignment> | null>(null);

const days = computed(() =>
    groupByDay(props.thread.messages, page.props.app.displayTimezone),
);

// Mode sélection (Q56 §2) : cocher des messages pour créer un ticket ou les
// ajouter à un ticket existant. Il se ferme au changement de conversation ;
// un rechargement du fil (messages précédents, temps réel) garde les cases
// cochées encore présentes.
const selecting = ref(false);
const selected = ref<Set<number>>(new Set());
const createIds = ref<number[] | null>(null);
const createOpen = ref(false);
const attachOpen = ref(false);

const canSelect = computed(
    () =>
        props.conversation.can.createTicket ||
        props.conversation.can.attachMessages,
);
const selectedMessages = computed(() =>
    inThreadOrder(props.thread.messages, selected.value),
);
const createMessages = computed(() =>
    inThreadOrder(props.thread.messages, new Set(createIds.value ?? [])),
);
const capReached = computed(() => selected.value.size >= MAX_SELECTION);

function openSelection(): void {
    if (canSelect.value) {
        selecting.value = true;
    }
}

function closeSelection(): void {
    selecting.value = false;
    selected.value = new Set();
    createOpen.value = false;
    attachOpen.value = false;
    createIds.value = null;
}

function toggleSelection(): void {
    if (selecting.value) {
        closeSelection();
    } else {
        openSelection();
    }
}

function toggleMessage(id: number): void {
    selected.value = toggleSelected(selected.value, id);
}

// Ouvre la création avec les messages cochés, ou avec un seul message (action rapide).
function createFromSelection(): void {
    if (
        selecting.value &&
        selected.value.size > 0 &&
        props.conversation.can.createTicket
    ) {
        createIds.value = selectedMessages.value.map((message) => message.id);
        createOpen.value = true;
    }
}

function createFromMessage(message: ThreadMessage): void {
    createIds.value = [message.id];
    createOpen.value = true;
}

function attachSelection(): void {
    if (selected.value.size > 0) {
        attachOpen.value = true;
    }
}

function onTicketCreated(): void {
    closeSelection();
}

watch(
    () => props.thread.messages,
    (messages) => {
        if (selected.value.size > 0) {
            selected.value = keepPresent(selected.value, messages);
        }
    },
);

const failedCount = computed(() => failedReplyCount(props.thread.messages));
const bannerVisible = computed(() => showFailureBanner(props.thread.messages));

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
    () => {
        quoted.value = null;
        closeSelection();
        void nextTick(scrollToBottom);
    },
);

// Nouveaux messages (Q49 §5). Le lecteur proche du bas suit le fil ; plus
// haut, le fil ne bouge pas et un bouton propose de descendre. L'annonce
// vocale passe par une zone dédiée : le fil entier n'est pas une zone `aria-live`.
const hasNewBelow = ref(false);
const announcement = ref('');
let announcementTimer: ReturnType<typeof setTimeout> | null = null;
let trackedConversation = props.conversation.id;
let knownIds = new Set(props.thread.messages.map((message) => message.id));
let lastMessageId = props.thread.messages.at(-1)?.id ?? null;

function announce(count: number): void {
    announcement.value = '';
    void nextTick(() => {
        announcement.value = newMessagesAnnouncement(count);
    });

    if (announcementTimer !== null) {
        clearTimeout(announcementTimer);
    }

    announcementTimer = setTimeout(() => {
        announcement.value = '';
    }, 5000);
}

// `flush: 'pre'` : la position de lecture se mesure avant la mise à jour du DOM.
watch(
    () => props.thread.messages,
    (messages) => {
        const last = messages.at(-1)?.id ?? null;

        // Autre conversation : un nouveau fil, rien à annoncer.
        if (props.conversation.id !== trackedConversation) {
            trackedConversation = props.conversation.id;
            knownIds = new Set(messages.map((message) => message.id));
            lastMessageId = last;
            hasNewBelow.value = false;
            announcement.value = '';

            return;
        }

        const fresh = unseenMessages(knownIds, lastMessageId, messages);

        knownIds = new Set(messages.map((message) => message.id));
        lastMessageId = last;

        if (fresh.length === 0) {
            return;
        }

        const incoming = countAnnounceable(fresh);

        if (incoming > 0) {
            announce(incoming);
        }

        if (stream.value === null || isNearBottom(stream.value)) {
            void nextTick(scrollToBottom);
        } else {
            hasNewBelow.value = true;
        }
    },
    { flush: 'pre' },
);

function onStreamScroll(): void {
    if (hasNewBelow.value && stream.value !== null && isNearBottom(stream.value)) {
        hasNewBelow.value = false;
    }
}

function showNewMessages(): void {
    scrollToBottom();
    hasNewBelow.value = false;
}

onBeforeUnmount(() => {
    if (announcementTimer !== null) {
        clearTimeout(announcementTimer);
    }
});

function quote(message: ThreadMessage): void {
    quoted.value = message;
    void nextTick(() => composer.value?.focus('reply'));
}

// « Réessayer » remet la même réponse en attente ; une réponse qui n'est plus
// en échec est refusée avec son message (Q45 §6).
function retryReply(message: ThreadMessage): void {
    router.post(
        retry({ conversation: props.conversation.id, message: message.id }).url,
        {},
        {
            preserveScroll: true,
            onStart: () => {
                retryingId.value = message.id;
            },
            onFinish: () => {
                retryingId.value = null;
            },
            onError: (errors) => {
                toast.error(errors.message ?? 'La relance a échoué.');
            },
        },
    );
}

defineExpose({
    focusComposer: (mode?: ComposerMode) => composer.value?.focus(mode),
    openSelection,
    closeSelection,
    createFromSelection,
    openAssignment: () => assignment.value?.openAssignment(),
});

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
                        ref="heading"
                        tabindex="-1"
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
                    v-if="canSelect"
                    type="button"
                    variant="ghost"
                    size="sm"
                    title="Sélectionner des messages ( S )"
                    :aria-pressed="selecting"
                    data-test="toggle-selection"
                    @click="toggleSelection"
                >
                    <ListChecks :stroke-width="1.75" />
                    Sélectionner des messages
                </Button>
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
                <ElementTags
                    :key="conversation.id"
                    element="conversations"
                    :id="conversation.id"
                    :tags="tags ?? []"
                />
                <div class="ml-auto flex flex-wrap items-center gap-2">
                    <ConversationAssignment
                        ref="assignment"
                        :key="conversation.id"
                        :conversation="conversation"
                        :teams="assignmentTeams ?? []"
                        @taken="heading?.focus()"
                    />
                    <ConversationActions
                        v-if="conversation.can.update"
                        :key="conversation.id"
                        :conversation="conversation"
                    />
                </div>
            </div>
        </header>

        <p
            v-if="bannerVisible"
            class="flex items-center gap-2 border-b bg-destructive/10 px-4 py-2 text-sm text-destructive"
            role="alert"
            data-test="failure-banner"
        >
            <CircleAlert
                class="size-4 shrink-0"
                :stroke-width="1.75"
                aria-hidden="true"
            />
            {{ failureBannerText(failedCount) }}
        </p>

        <p class="sr-only" role="status" aria-live="polite" data-test="thread-announcer">
            {{ announcement }}
        </p>

        <div class="relative flex min-h-0 flex-1 flex-col">
            <div
                ref="stream"
                class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto px-4 py-4"
                data-test="thread-stream"
                @scroll.passive="onStreamScroll"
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
                        :can-reply="conversation.can.reply"
                        :retrying="retryingId === message.id"
                        :selecting="selecting"
                        :selectable="isSelectable(message)"
                        :selected="selected.has(message.id)"
                        :select-disabled="capReached && !selected.has(message.id)"
                        :can-create-ticket="conversation.can.createTicket"
                        @toggle-select="toggleMessage(message.id)"
                        @create-ticket="createFromMessage(message)"
                        @retry="retryReply(message)"
                        @quote="quote(message)"
                    />
                </template>
            </div>

            <Button
                v-if="hasNewBelow"
                type="button"
                size="sm"
                class="absolute bottom-3 left-1/2 -translate-x-1/2 shadow-md"
                data-test="new-messages"
                @click="showNewMessages"
            >
                Nouveaux messages <span aria-hidden="true">↓</span>
            </Button>
        </div>

        <SelectionBar
            v-if="selecting"
            :count="selected.size"
            :can-create="conversation.can.createTicket"
            :can-attach="conversation.can.attachMessages"
            :ticket-total="conversationTickets?.total ?? 0"
            @create="createFromSelection"
            @attach="attachSelection"
            @cancel="closeSelection"
        />

        <ReplyComposer
            v-if="conversation.can.reply || conversation.can.addNote"
            ref="composer"
            :key="conversation.id"
            :conversation="conversation"
            :can="conversation.can"
            :attachment-rules="attachmentRules"
            :mentionables="mentionables"
            :group-members="groupMembers"
            :canned-responses="cannedResponses"
            :quote="quoted"
            @clear-quote="quoted = null"
            @sent="nextTick(scrollToBottom)"
        />

        <NewTicketDialog
            v-if="conversation.can.createTicket"
            v-model:open="createOpen"
            :team-options="teamOptions ?? []"
            :customer-options="customerOptions"
            :source="{
                conversationId: conversation.id,
                messages: createMessages,
                teamId: conversation.team?.id ?? null,
            }"
            @created="onTicketCreated"
        />
        <AddToTicketDialog
            v-if="conversation.can.attachMessages"
            v-model:open="attachOpen"
            :conversation-id="conversation.id"
            :message-ids="selectedMessages.map((message) => message.id)"
            :tickets="conversationTickets?.data ?? []"
            @added="closeSelection"
        />
    </section>
</template>
