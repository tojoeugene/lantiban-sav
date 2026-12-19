<script setup lang="ts">
import { computed } from 'vue';
import { cn } from '@/lib/utils';
import { TicketStatus, TicketStatusLabels } from '@/types/enums.generated';

// Pastille de statut d'un ticket : point coloré + libellé, jamais la couleur
// seule (DESIGN.md). Résolu et fermé s'éteignent ; en attente se signale.
const props = defineProps<{
    status: TicketStatus;
}>();

const dot = computed(() => {
    switch (props.status) {
        case TicketStatus.New:
            return 'bg-primary';
        case TicketStatus.Open:
            return 'bg-success';
        case TicketStatus.Pending:
            return 'bg-warning';
        default:
            return 'bg-muted-foreground';
    }
});
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full border bg-muted px-2 py-px text-xs whitespace-nowrap"
        data-test="ticket-status"
    >
        <span aria-hidden="true" :class="cn('size-1.5 rounded-full', dot)" />
        {{ TicketStatusLabels[status] }}
    </span>
</template>
