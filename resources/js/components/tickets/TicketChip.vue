<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show } from '@/routes/tickets';
import type { TicketBadge } from '@/types';
import { TicketStatusLabels } from '@/types/enums.generated';

// Pastille d'un ticket sous un message (Q56 §6) : « {numéro} · {statut} » en
// police à chasse fixe, lien vers le ticket (DESIGN.md `ticket-chip`).
defineProps<{
    ticket: TicketBadge;
}>();
</script>

<template>
    <Link
        :href="show(ticket.id)"
        class="inline-flex items-center rounded-sm border bg-card px-1.5 py-px font-mono text-xs text-primary hover:underline"
        data-test="ticket-chip"
    >
        {{ ticket.number }} · {{ TicketStatusLabels[ticket.status] }}
    </Link>
</template>
