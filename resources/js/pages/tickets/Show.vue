<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import { ref } from 'vue';
import PriorityIndicator from '@/components/conversations/PriorityIndicator.vue';
import ElementTags from '@/components/tags/ElementTags.vue';
import EditTicketDialog from '@/components/tickets/EditTicketDialog.vue';
import LinkedMessages from '@/components/tickets/LinkedMessages.vue';
import TicketAssignment from '@/components/tickets/TicketAssignment.vue';
import TicketComments from '@/components/tickets/TicketComments.vue';
import TicketHistory from '@/components/tickets/TicketHistory.vue';
import TicketStatusBadge from '@/components/tickets/TicketStatusBadge.vue';
import TicketStatusMenu from '@/components/tickets/TicketStatusMenu.vue';
import { Button } from '@/components/ui/button';
import { useTicketRealtime } from '@/composables/useRealtime';
import { useShortcuts } from '@/composables/useShortcuts';
import { formatDueDate, formatFull, formatRelative } from '@/lib/dates';
import type { Mentionable } from '@/lib/mentions';
import { LINKED_ONLY_HINT, showsLinkedOnlyHint } from '@/lib/tickets';
import { show as showCustomer } from '@/routes/customers';
import { show as showConversation } from '@/routes/conversations';
import { index } from '@/routes/tickets';
import type {
    CustomerOption,
    LinkedMessage,
    Tag,
    TicketComment,
    TicketDetail,
    TicketDetailCan,
    TicketHistoryEntry,
    TicketTeamOption,
} from '@/types';
import { TicketPriorityLabels } from '@/types/enums.generated';

const props = defineProps<{
    ticket: TicketDetail;
    linkedMessages: LinkedMessage[];
    comments: TicketComment[];
    history: TicketHistoryEntry[];
    tags: Tag[];
    can: TicketDetailCan;
    // Fiches proposées par le champ Client de « Modifier » ; absentes tant que le serveur n'a pas répondu.
    customerOptions?: CustomerOption[];
    // Équipes et membres du dialogue « Affecter » ; vide sans le droit d'affecter.
    assignmentTeams?: TicketTeamOption[];
    // Collègues du menu « @ » d'un commentaire, lus à la demande (Q74).
    mentionables?: Mentionable[];
}>();

const page = usePage();
const editing = ref(false);
const heading = ref<HTMLElement | null>(null);
const assignment = ref<InstanceType<typeof TicketAssignment> | null>(null);

// Détail en direct (Q63) : le commentaire en cours et le dialogue ouvert restent.
useTicketRealtime(() => ({ openTicketId: props.ticket.id }));

useShortcuts((key, event) => {
    if (key === 'a') {
        event.preventDefault();
        assignment.value?.openAssignment();
    }
});
</script>

<template>
    <Head :title="ticket.number" />

    <div class="flex-1 overflow-y-auto px-6 pt-5 pb-8">
        <p class="mb-2">
            <Link :href="index()" class="text-primary hover:underline">
                ← Tickets
            </Link>
        </p>

        <header class="mb-4 flex items-start justify-between gap-3">
            <div>
                <span class="font-mono text-muted-foreground" data-test="ticket-number">
                    {{ ticket.number }}
                </span>
                <h1
                    ref="heading"
                    tabindex="-1"
                    class="text-[22px] leading-tight font-semibold tracking-[-0.01em]"
                    data-test="ticket-title"
                >
                    {{ ticket.title }}
                </h1>
                <p v-if="ticket.conversationId !== null" class="mt-1">
                    <Link
                        :href="showConversation(ticket.conversationId)"
                        class="text-primary hover:underline"
                        data-test="ticket-conversation-link"
                    >
                        Voir dans la conversation
                    </Link>
                </p>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <TicketAssignment
                    ref="assignment"
                    :key="ticket.id"
                    :ticket="ticket"
                    :can="can"
                    :teams="assignmentTeams ?? []"
                    @taken="heading?.focus()"
                />
                <Button
                    v-if="can.update"
                    variant="outline"
                    data-test="edit-ticket"
                    @click="editing = true"
                >
                    <Pencil />
                    Modifier
                </Button>
            </div>
        </header>

        <div class="grid items-start gap-4 lg:grid-cols-[1fr_22rem]">
            <div class="flex flex-col gap-4">
                <section class="rounded-lg border bg-card" aria-labelledby="description">
                    <h2
                        id="description"
                        class="border-b px-4 py-3 text-base leading-tight font-semibold"
                    >
                        Description
                    </h2>
                    <p
                        v-if="ticket.description"
                        class="px-4 py-3 whitespace-pre-wrap"
                        data-test="ticket-description"
                    >
                        {{ ticket.description }}
                    </p>
                    <p
                        v-else
                        class="px-4 py-3 text-muted-foreground"
                        data-test="ticket-description"
                    >
                        Aucune description.
                    </p>
                </section>

                <section
                    v-if="ticket.hasConversation"
                    class="rounded-lg border bg-card"
                    aria-labelledby="linked-messages"
                >
                    <h2
                        id="linked-messages"
                        class="border-b px-4 py-3 text-base leading-tight font-semibold"
                    >
                        Messages liés ({{ linkedMessages.length }})
                    </h2>
                    <LinkedMessages :messages="linkedMessages" />
                    <p
                        v-if="showsLinkedOnlyHint(ticket)"
                        class="border-t px-4 py-2 text-xs text-muted-foreground"
                        data-test="linked-only-hint"
                    >
                        {{ LINKED_ONLY_HINT }}
                    </p>
                </section>
                <section
                    v-else
                    class="rounded-lg border bg-card"
                    aria-labelledby="conversation"
                >
                    <h2
                        id="conversation"
                        class="border-b px-4 py-3 text-base leading-tight font-semibold"
                    >
                        Conversation
                    </h2>
                    <p
                        class="px-4 py-3 text-muted-foreground"
                        data-test="ticket-no-conversation"
                    >
                        Ticket sans conversation
                    </p>
                </section>

                <TicketComments
                    :key="ticket.id"
                    :ticket-id="ticket.id"
                    :comments="comments"
                    :can-comment="can.comment"
                    :mentionables="mentionables"
                />

                <TicketHistory :entries="history" />
            </div>

            <section class="rounded-lg border bg-card" aria-labelledby="details">
                <h2
                    id="details"
                    class="border-b px-4 py-3 text-base leading-tight font-semibold"
                >
                    Détails
                </h2>
                <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1.5 px-4 py-3">
                    <dt class="text-muted-foreground">Statut</dt>
                    <dd>
                        <TicketStatusMenu
                            v-if="can.changeStatus"
                            :ticket-id="ticket.id"
                            :status="ticket.status"
                        />
                        <TicketStatusBadge v-else :status="ticket.status" />
                    </dd>
                    <dt class="text-muted-foreground">Priorité</dt>
                    <dd>
                        <PriorityIndicator
                            :priority="ticket.priority"
                            :label="TicketPriorityLabels[ticket.priority]"
                        />
                    </dd>
                    <dt class="text-muted-foreground">Équipe</dt>
                    <dd data-test="ticket-team">{{ ticket.team?.name ?? '—' }}</dd>
                    <dt class="text-muted-foreground">Responsable</dt>
                    <dd data-test="ticket-assignee">
                        <template v-if="ticket.assignee">
                            {{ ticket.assignee.name }}
                        </template>
                        <span v-else class="text-muted-foreground">Non affecté</span>
                    </dd>
                    <dt class="text-muted-foreground">Échéance</dt>
                    <dd data-test="ticket-due">
                        {{ formatDueDate(ticket.dueAt) || '—' }}
                        <span
                            v-if="ticket.overdue"
                            class="ml-1.5 font-semibold text-destructive"
                            data-test="ticket-overdue"
                        >
                            En retard
                        </span>
                    </dd>
                    <dt class="text-muted-foreground">Client</dt>
                    <dd data-test="ticket-customer">
                        <Link
                            v-if="ticket.customer"
                            :href="showCustomer(ticket.customer.id)"
                            class="text-primary hover:underline"
                        >
                            {{ ticket.customer.name }}
                        </Link>
                        <template v-else>—</template>
                    </dd>
                    <dt class="text-muted-foreground">Demandeur</dt>
                    <dd data-test="ticket-requester">
                        {{ ticket.requester?.name ?? '—' }}
                    </dd>
                    <dt class="text-muted-foreground">Créé</dt>
                    <dd>
                        <time
                            :datetime="ticket.createdAt"
                            :title="formatFull(ticket.createdAt, page.props.app.displayTimezone)"
                            data-test="ticket-created"
                        >
                            {{ formatRelative(ticket.createdAt, page.props.app.displayTimezone) }}
                        </time>
                    </dd>
                    <dt class="text-muted-foreground">Tags</dt>
                    <dd class="min-w-0">
                        <ElementTags
                            :key="ticket.id"
                            element="tickets"
                            :id="ticket.id"
                            :tags="tags"
                        />
                    </dd>
                </dl>
            </section>
        </div>

        <EditTicketDialog
            v-if="can.update"
            :key="ticket.id"
            v-model:open="editing"
            :ticket="ticket"
            :customer-options="customerOptions"
        />
    </div>
</template>
