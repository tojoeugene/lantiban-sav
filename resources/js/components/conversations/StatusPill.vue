<script setup lang="ts">
import { computed } from 'vue';
import { cn } from '@/lib/utils';
import {
    ConversationStatus,
    ConversationStatusLabels,
} from '@/types/enums.generated';

// Pastille de statut : point coloré + libellé, jamais la couleur seule (DESIGN.md).
const props = defineProps<{
    status: ConversationStatus;
}>();

const isOpen = computed(() => props.status === ConversationStatus.Open);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full border bg-muted px-2 py-px text-xs whitespace-nowrap"
        data-test="status-pill"
    >
        <span
            aria-hidden="true"
            :class="
                cn(
                    'size-1.5 rounded-full',
                    isOpen ? 'bg-success' : 'bg-muted-foreground',
                )
            "
        />
        {{ ConversationStatusLabels[status] }}
    </span>
</template>
