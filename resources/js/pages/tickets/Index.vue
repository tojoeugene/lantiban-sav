<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import ConversationListPagination from '@/components/conversations/ConversationListPagination.vue';
import NewTicketDialog from '@/components/tickets/NewTicketDialog.vue';
import TicketListFilters from '@/components/tickets/TicketListFilters.vue';
import TicketRows from '@/components/tickets/TicketRows.vue';
import { Button } from '@/components/ui/button';
import { useTicketRealtime } from '@/composables/useRealtime';
import {
    clearedFilters,
    hasTicketFilter,
    TICKET_LIST_COPY,
    ticketListQuery,
} from '@/lib/ticketList';
import { index } from '@/routes/tickets';
import type {
    CustomerOption,
    TicketList,
    TicketListFilterOptions,
    TicketListFilters as Filters,
    TicketsCan,
    TicketTeamOption,
} from '@/types';

defineProps<{
    tickets: TicketList;
    filters: Filters;
    filterOptions: TicketListFilterOptions;
    can: TicketsCan;
    teamOptions: TicketTeamOption[];
    // Fiches proposées par le champ Client, lues à la demande.
    customerOptions?: CustomerOption[];
}>();

const dialogOpen = ref(false);

// Liste en direct (Q63) : un signal de ticket recharge les lignes et le compteur.
useTicketRealtime(() => ({}));

// La vue et les filtres vivent dans l'URL ; un changement repart de la première page.
function applyFilters(next: Filters): void {
    router.get(index.url(), ticketListQuery(next), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}
</script>

<template>
    <Head title="Tickets" />

    <div class="flex-1 overflow-y-auto px-6 pt-5 pb-8">
        <header class="mb-4 flex items-center gap-3">
            <h1 class="text-[22px] leading-tight font-semibold tracking-[-0.01em]">
                Tickets
            </h1>
            <div v-if="can.create" class="ml-auto">
                <Button data-test="new-ticket" @click="dialogOpen = true">
                    <Plus />
                    Nouveau ticket
                </Button>
            </div>
        </header>

        <TicketListFilters
            :filters="filters"
            :options="filterOptions"
            @change="applyFilters"
        />

        <div
            v-if="tickets.data.length === 0"
            class="flex flex-col items-center gap-2 rounded-lg border bg-card px-4 py-10 text-center text-muted-foreground"
            data-test="empty-tickets"
        >
            <p class="font-medium text-foreground">
                {{ hasTicketFilter(filters) ? TICKET_LIST_COPY.noMatch : TICKET_LIST_COPY.empty }}
            </p>
            <Button
                v-if="hasTicketFilter(filters)"
                type="button"
                variant="link"
                size="sm"
                data-test="empty-clear-filters"
                @click="applyFilters(clearedFilters(filters))"
            >
                {{ TICKET_LIST_COPY.clear }}
            </Button>
        </div>

        <div v-else class="overflow-hidden rounded-lg border bg-card">
            <TicketRows :tickets="tickets.data" detailed />
            <ConversationListPagination
                :pagination="tickets.pagination"
                label="Pagination des tickets"
            />
        </div>

        <NewTicketDialog
            v-if="can.create"
            v-model:open="dialogOpen"
            :team-options="teamOptions"
            :customer-options="customerOptions"
        />
    </div>
</template>
