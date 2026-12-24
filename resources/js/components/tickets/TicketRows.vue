<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import PriorityIndicator from '@/components/conversations/PriorityIndicator.vue';
import TicketStatusBadge from '@/components/tickets/TicketStatusBadge.vue';
import { formatDueDate, formatFull, formatRelative } from '@/lib/dates';
import { TICKET_LIST_COPY } from '@/lib/ticketList';
import { show } from '@/routes/tickets';
import type { TicketListRow, TicketRow } from '@/types';
import { TicketPriorityLabels } from '@/types/enums.generated';

// Tableau des tickets d'une liste ou d'une fiche client : numéro, titre,
// statut, priorité, équipe, responsable (« Non affecté »), échéance. La liste
// (`detailed`) ajoute client, « En retard », date de création et demandeur.
const props = defineProps<{
    tickets: TicketRow[] | TicketListRow[];
    detailed?: boolean;
}>();

const page = usePage();
const timeZone = computed(() => page.props.app.displayTimezone);

// Les champs détaillés ne sont lus que si `detailed`.
const rows = computed(() => props.tickets as TicketListRow[]);
</script>

<template>
    <div class="overflow-x-auto">
        <table class="w-full border-collapse text-left">
            <thead>
                <tr class="border-b text-[12.5px] text-muted-foreground">
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Numéro</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Titre</th>
                    <th v-if="detailed" scope="col" class="px-3.5 py-2.5 font-semibold">Client</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Statut</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Priorité</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Équipe</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Responsable</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Échéance</th>
                    <th v-if="detailed" scope="col" class="px-3.5 py-2.5 font-semibold">Créé le</th>
                    <th v-if="detailed" scope="col" class="px-3.5 py-2.5 font-semibold">Demandeur</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="ticket in rows"
                    :key="ticket.id"
                    class="border-b last:border-b-0 hover:bg-accent"
                    data-test="ticket-row"
                >
                    <td class="px-3.5 py-2.5 font-mono whitespace-nowrap">
                        <Link
                            :href="show(ticket.id)"
                            class="font-semibold text-primary hover:underline"
                        >
                            {{ ticket.number }}
                        </Link>
                    </td>
                    <td class="px-3.5 py-2.5">{{ ticket.title }}</td>
                    <td v-if="detailed" class="px-3.5 py-2.5">
                        {{ ticket.customer?.name ?? TICKET_LIST_COPY.none }}
                    </td>
                    <td class="px-3.5 py-2.5">
                        <TicketStatusBadge :status="ticket.status" />
                    </td>
                    <td class="px-3.5 py-2.5">
                        <PriorityIndicator
                            :priority="ticket.priority"
                            :label="TicketPriorityLabels[ticket.priority]"
                        />
                    </td>
                    <td class="px-3.5 py-2.5">{{ ticket.team?.name ?? TICKET_LIST_COPY.none }}</td>
                    <td class="px-3.5 py-2.5">
                        <template v-if="ticket.assignee">
                            {{ ticket.assignee.name }}
                        </template>
                        <span v-else class="text-muted-foreground">
                            {{ TICKET_LIST_COPY.unassigned }}
                        </span>
                    </td>
                    <td class="px-3.5 py-2.5 whitespace-nowrap">
                        {{ formatDueDate(ticket.dueAt) || TICKET_LIST_COPY.none }}
                        <span
                            v-if="detailed && ticket.overdue"
                            class="ml-1.5 font-semibold text-destructive"
                            data-test="ticket-overdue"
                        >
                            {{ TICKET_LIST_COPY.overdue }}
                        </span>
                    </td>
                    <td
                        v-if="detailed"
                        class="px-3.5 py-2.5 whitespace-nowrap"
                        :title="formatFull(ticket.createdAt, timeZone)"
                    >
                        {{ formatRelative(ticket.createdAt, timeZone) }}
                    </td>
                    <td v-if="detailed" class="px-3.5 py-2.5">
                        {{ ticket.requester?.name ?? TICKET_LIST_COPY.none }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
