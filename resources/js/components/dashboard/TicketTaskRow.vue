<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PriorityIndicator from '@/components/conversations/PriorityIndicator.vue';
import TicketStatusBadge from '@/components/tickets/TicketStatusBadge.vue';
import { formatDueDate } from '@/lib/dates';
import { TICKET_LIST_COPY } from '@/lib/ticketList';
import { show } from '@/routes/tickets';
import type { TicketListRow } from '@/types';
import { TicketPriorityLabels } from '@/types/enums.generated';

// Ligne d'une liste de tickets du tableau de bord : le lien couvre la ligne,
// l'action (« M'affecter ») reste au-dessus de lui.
defineProps<{
    ticket: TicketListRow;
}>();
</script>

<template>
    <li
        class="relative flex flex-wrap items-center gap-3 px-4 py-2.5 hover:bg-accent"
        data-test="task-row"
    >
        <!-- Fenêtre étroite : l'action passe à la ligne avant d'écraser le titre. -->
        <div class="min-w-48 flex-1">
            <Link
                :href="show(ticket.id)"
                class="flex min-w-0 items-baseline gap-2 after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset"
            >
                <span
                    class="shrink-0 font-mono text-xs whitespace-nowrap text-muted-foreground"
                >
                    {{ ticket.number }}
                </span>
                <span class="truncate font-semibold">{{ ticket.title }}</span>
            </Link>
            <p
                class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12.5px] text-muted-foreground"
            >
                <TicketStatusBadge :status="ticket.status" />
                <PriorityIndicator
                    :priority="ticket.priority"
                    :label="TicketPriorityLabels[ticket.priority]"
                />
                <span v-if="ticket.team">· {{ ticket.team.name }}</span>
                <span v-if="ticket.dueAt">
                    · Échéance {{ formatDueDate(ticket.dueAt) }}
                </span>
                <span
                    v-if="ticket.overdue"
                    class="font-semibold text-destructive"
                    data-test="ticket-overdue"
                >
                    {{ TICKET_LIST_COPY.overdue }}
                </span>
            </p>
        </div>
        <div v-if="$slots.action" class="relative shrink-0">
            <slot name="action" />
        </div>
    </li>
</template>
