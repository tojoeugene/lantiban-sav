<script setup lang="ts">
import {
    ConversationPriority,
    ConversationPriorityLabels,
    type TicketPriority,
} from '@/types/enums.generated';

// Indicateur de priorité (DESIGN.md) : urgente = triangle plein, haute = carré
// plein, normale = texte seul, basse = carré vide. Toujours avec son libellé.
// Les priorités de ticket ont les mêmes valeurs (R15, R25) : l'appelant donne
// alors leur libellé par `label`.
defineProps<{
    priority: ConversationPriority | TicketPriority;
    label?: string;
}>();
</script>

<template>
    <span
        class="inline-flex items-center gap-1 whitespace-nowrap"
        :class="{
            'font-medium text-destructive':
                priority === ConversationPriority.Urgent,
            'font-medium text-warning': priority === ConversationPriority.High,
            'text-muted-foreground': priority === ConversationPriority.Low,
        }"
        data-test="priority-indicator"
    >
        <svg
            v-if="priority === ConversationPriority.Urgent"
            aria-hidden="true"
            viewBox="0 0 10 10"
            class="size-2.5 fill-destructive"
            data-shape="triangle"
        >
            <path d="M5 1 L9.5 9 H0.5 Z" />
        </svg>
        <span
            v-else-if="priority === ConversationPriority.High"
            aria-hidden="true"
            class="size-2 bg-warning"
            data-shape="square"
        />
        <span
            v-else-if="priority === ConversationPriority.Low"
            aria-hidden="true"
            class="size-2 border border-muted-foreground"
            data-shape="square-outline"
        />
        {{ label ?? ConversationPriorityLabels[priority] }}
    </span>
</template>
