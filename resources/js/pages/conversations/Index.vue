<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useMediaQuery } from '@vueuse/core';
import { MessagesSquare } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ContextPanel from '@/components/conversations/ContextPanel.vue';
import ConversationFiltersBar from '@/components/conversations/ConversationFilters.vue';
import ConversationListPagination from '@/components/conversations/ConversationListPagination.vue';
import ConversationRowItem from '@/components/conversations/ConversationRow.vue';
import ConversationThread from '@/components/conversations/ConversationThread.vue';
import { Button } from '@/components/ui/button';
import { useConversationRealtime } from '@/composables/useRealtime';
import { index, show } from '@/routes/conversations';
import type {
    AttachmentRules,
    ConversationDetail,
    ConversationFilterOptions,
    ConversationFilters,
    ConversationHistoryEntry,
    ConversationPagination,
    ConversationRow,
    ConversationThreadData,
    ConversationTicketList,
    CustomerOption,
    TicketTeamOption,
} from '@/types';

const threadView = ref<InstanceType<typeof ConversationThread> | null>(null);

const props = defineProps<{
    conversations: {
        data: ConversationRow[];
        pagination: ConversationPagination;
    };
    filters: ConversationFilters;
    filterOptions: ConversationFilterOptions;
    conversation: ConversationDetail | null;
    thread: ConversationThreadData | null;
    attachmentRules?: AttachmentRules;
    conversationChannel?: string;
    customerOptions?: CustomerOption[];
    conversationTickets?: ConversationTicketList;
    teamOptions?: TicketTeamOption[];
    assignmentTeams?: TicketTeamOption[];
    conversationHistory?: ConversationHistoryEntry[];
}>();

// Liste et fil en direct (Q49) : un événement recharge la liste, le compteur
// et, pour la conversation ouverte, le fil.
useConversationRealtime(() => props.conversationChannel);

// Clés d'URL des filtres (ConversationFilters::KEY_*) : l'URL est partageable.
type FilterQuery = {
    type?: string;
    equipe?: number;
    agent_id?: number;
    non_affectees?: string;
};

function filterQuery(filters: ConversationFilters): FilterQuery {
    const query: FilterQuery = {};

    if (filters.type !== null) {
        query.type = filters.type;
    }

    if (filters.teamId !== null) {
        query.equipe = filters.teamId;
    }

    if (filters.agentId !== null) {
        query.agent_id = filters.agentId;
    }

    if (filters.unassigned) {
        query.non_affectees = '1';
    }

    return query;
}

const hasFilter = computed(
    () => Object.keys(filterQuery(props.filters)).length > 0,
);

// Une ligne ouvre sa conversation en gardant les filtres et la page.
function rowHref(row: ConversationRow) {
    const page = props.conversations.pagination.currentPage;

    return show(row.id, {
        query: { ...filterQuery(props.filters), ...(page > 1 ? { page } : {}) },
    });
}

// Un changement de filtre garde la conversation ouverte et repart de la
// première page, avec le premier bloc de messages.
function applyFilters(next: ConversationFilters): void {
    const path = props.conversation
        ? show.url(props.conversation.id)
        : index.url();

    router.get(path, filterQuery(next), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function changeFilters(patch: Partial<ConversationFilters>): void {
    applyFilters({ ...props.filters, ...patch });
}

function clearFilters(): void {
    applyFilters({
        type: null,
        teamId: null,
        agentId: null,
        unassigned: false,
    });
}

// Panneau de contexte : ouvert d'office dès 1440 px, replié en dessous ; le
// bouton et `]` le basculent.
const wide = useMediaQuery('(min-width: 1440px)');
const contextOverride = ref<boolean | null>(null);
const contextOpen = computed(() => contextOverride.value ?? wide.value);

function toggleContext(): void {
    contextOverride.value = !contextOpen.value;
}

function isTyping(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) {
        return false;
    }

    return (
        ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) ||
        target.isContentEditable ||
        target.closest(
            '[role="combobox"], [role="listbox"], [role="dialog"], [role="menu"]',
        ) !== null
    );
}

function moveSelection(step: 1 | -1): void {
    const rows = props.conversations.data;

    if (rows.length === 0) {
        return;
    }

    const current = rows.findIndex(
        (row) => row.id === props.conversation?.id,
    );
    const target = current === -1 ? (step === 1 ? 0 : rows.length - 1) : current + step;
    const row = rows[target];

    if (row !== undefined) {
        router.visit(rowHref(row), { preserveState: true, preserveScroll: true });
    }
}

function onKeydown(event: KeyboardEvent): void {
    if (
        event.defaultPrevented ||
        event.ctrlKey ||
        event.metaKey ||
        event.altKey ||
        isTyping(event.target)
    ) {
        return;
    }

    if (event.key === 'j' || event.key === 'J') {
        event.preventDefault();
        moveSelection(1);
    } else if (event.key === 'k' || event.key === 'K') {
        event.preventDefault();
        moveSelection(-1);
    } else if (event.key === ']') {
        event.preventDefault();
        toggleContext();
    } else if (
        (event.key === 'r' || event.key === 'R') &&
        props.conversation?.can.reply
    ) {
        event.preventDefault();
        threadView.value?.focusComposer('reply');
    } else if (
        (event.key === 'n' || event.key === 'N') &&
        props.conversation?.can.addNote
    ) {
        event.preventDefault();
        threadView.value?.focusComposer('note');
    } else if (event.key === 's' || event.key === 'S') {
        // Sans effet sans le droit de créer un ticket ou d'y ajouter des messages (Q56 §2).
        event.preventDefault();
        threadView.value?.openSelection();
    } else if (event.key === 't' || event.key === 'T') {
        event.preventDefault();
        threadView.value?.createFromSelection();
    } else if (event.key === 'Escape') {
        threadView.value?.closeSelection();
    }
}

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));

// La ligne ouverte reste visible dans la liste quand J / K la déplace.
const list = ref<HTMLElement | null>(null);

watch(
    () => props.conversation?.id,
    (id) => {
        if (id === undefined) {
            return;
        }

        void nextTick(() =>
            list.value
                ?.querySelector(`[data-conversation-id="${id}"]`)
                ?.scrollIntoView({ block: 'nearest' }),
        );
    },
);
</script>

<template>
    <Head title="Conversations" />

    <div class="flex min-h-0 flex-1 overflow-hidden">
        <section
            class="flex w-list shrink-0 flex-col border-r bg-card"
            aria-label="Liste des conversations"
        >
            <div class="flex flex-col gap-3 border-b px-3 py-3">
                <h1
                    class="text-[22px] leading-tight font-semibold tracking-[-0.01em]"
                >
                    Conversations
                </h1>
                <ConversationFiltersBar
                    :filters="filters"
                    :options="filterOptions"
                    @change="changeFilters"
                    @clear="clearFilters"
                />
            </div>

            <div ref="list" class="min-h-0 flex-1 overflow-y-auto">
                <ConversationRowItem
                    v-for="row in conversations.data"
                    :key="row.id"
                    :conversation="row"
                    :href="rowHref(row)"
                    :selected="row.id === conversation?.id"
                />

                <div
                    v-if="conversations.data.length === 0"
                    class="flex flex-col items-center gap-2 px-4 py-10 text-center text-muted-foreground"
                    data-test="empty-list"
                >
                    <MessagesSquare class="size-6" :stroke-width="1.75" />
                    <template v-if="hasFilter">
                        <p class="font-medium text-foreground">
                            Aucune conversation ne correspond à ces filtres.
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="clearFilters"
                        >
                            Effacer les filtres
                        </Button>
                    </template>
                    <template v-else>
                        <p class="font-medium text-foreground">
                            Aucune conversation pour l'instant.
                        </p>
                        <p>Les messages reçus par vos bots apparaîtront ici.</p>
                    </template>
                </div>
            </div>

            <ConversationListPagination
                :pagination="conversations.pagination"
            />
        </section>

        <template v-if="conversation && thread">
            <ConversationThread
                ref="threadView"
                :conversation="conversation"
                :thread="thread"
                :attachment-rules="attachmentRules"
                :context-open="contextOpen"
                :conversation-tickets="conversationTickets"
                :team-options="teamOptions"
                :assignment-teams="assignmentTeams"
                :customer-options="customerOptions"
                @toggle-context="toggleContext"
            />
            <ContextPanel
                v-if="contextOpen"
                :conversation="conversation"
                :conversation-tickets="conversationTickets"
                :customer-options="customerOptions"
                :conversation-history="conversationHistory"
            />
        </template>
        <div
            v-else
            class="grid min-w-0 flex-1 place-items-center text-muted-foreground"
            data-test="no-selection"
        >
            <div class="flex flex-col items-center gap-2">
                <MessagesSquare class="size-6" :stroke-width="1.75" />
                <p>Sélectionnez une conversation pour l'afficher.</p>
            </div>
        </div>
    </div>
</template>
