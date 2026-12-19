<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PriorityIndicator from '@/components/conversations/PriorityIndicator.vue';
import TicketStatusBadge from '@/components/tickets/TicketStatusBadge.vue';
import { formatDueDate } from '@/lib/dates';
import { show } from '@/routes/tickets';
import type { TicketRow } from '@/types';
import { TicketPriorityLabels } from '@/types/enums.generated';

// Tableau des tickets d'une liste ou d'une fiche client : numéro, titre,
// statut, priorité, équipe, responsable (« Non affecté »), échéance.
defineProps<{
    tickets: TicketRow[];
}>();
</script>

<template>
    <div class="overflow-x-auto">
        <table class="w-full border-collapse text-left">
            <thead>
                <tr class="border-b text-[12.5px] text-muted-foreground">
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Numéro</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Titre</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Statut</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Priorité</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Équipe</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Responsable</th>
                    <th scope="col" class="px-3.5 py-2.5 font-semibold">Échéance</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="ticket in tickets"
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
                    <td class="px-3.5 py-2.5">
                        <TicketStatusBadge :status="ticket.status" />
                    </td>
                    <td class="px-3.5 py-2.5">
                        <PriorityIndicator
                            :priority="ticket.priority"
                            :label="TicketPriorityLabels[ticket.priority]"
                        />
                    </td>
                    <td class="px-3.5 py-2.5">{{ ticket.team?.name ?? '—' }}</td>
                    <td class="px-3.5 py-2.5">
                        <template v-if="ticket.assignee">
                            {{ ticket.assignee.name }}
                        </template>
                        <span v-else class="text-muted-foreground">Non affecté</span>
                    </td>
                    <td class="px-3.5 py-2.5 whitespace-nowrap">
                        {{ formatDueDate(ticket.dueAt) || '—' }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
