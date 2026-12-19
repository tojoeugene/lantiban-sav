<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import ConversationListPagination from '@/components/conversations/ConversationListPagination.vue';
import NewTicketDialog from '@/components/tickets/NewTicketDialog.vue';
import TicketRows from '@/components/tickets/TicketRows.vue';
import { Button } from '@/components/ui/button';
import type {
    CustomerOption,
    TicketList,
    TicketsCan,
    TicketTeamOption,
} from '@/types';

defineProps<{
    tickets: TicketList;
    can: TicketsCan;
    teamOptions: TicketTeamOption[];
    // Fiches proposées par le champ Client, lues à la demande.
    customerOptions?: CustomerOption[];
}>();

const dialogOpen = ref(false);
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

        <div
            v-if="tickets.data.length === 0"
            class="flex flex-col items-center gap-2 rounded-lg border bg-card px-4 py-10 text-center text-muted-foreground"
            data-test="empty-tickets"
        >
            <p class="font-medium text-foreground">Aucun ticket pour l'instant.</p>
        </div>

        <div v-else class="overflow-hidden rounded-lg border bg-card">
            <TicketRows :tickets="tickets.data" />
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
