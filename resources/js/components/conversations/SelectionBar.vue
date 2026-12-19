<script setup lang="ts">
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { selectionLabel } from '@/lib/selection';

// Barre du mode sélection (Q56 §2) : le nombre de messages cochés et les
// actions permises. « Créer un ticket » demande au moins un message ;
// « Ajouter à un ticket existant » aussi, et un ticket visible dans la
// conversation.
const props = defineProps<{
    count: number;
    canCreate: boolean;
    canAttach: boolean;
    ticketTotal: number;
}>();

const emit = defineEmits<{
    create: [];
    attach: [];
    cancel: [];
}>();

const label = computed(() => selectionLabel(props.count));
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-2 bg-foreground px-5 py-2 text-card"
        role="region"
        aria-label="Sélection"
        data-test="selection-bar"
    >
        <span class="mr-auto font-medium" aria-live="polite" data-test="selection-label">
            {{ label }}
        </span>
        <Button
            v-if="canCreate"
            type="button"
            size="sm"
            :disabled="count === 0"
            data-test="selection-create"
            @click="emit('create')"
        >
            Créer un ticket
        </Button>
        <Button
            v-if="canAttach"
            type="button"
            variant="secondary"
            size="sm"
            :disabled="count === 0 || ticketTotal === 0"
            data-test="selection-attach"
            @click="emit('attach')"
        >
            Ajouter à un ticket existant
        </Button>
        <Button
            type="button"
            variant="secondary"
            size="sm"
            data-test="selection-cancel"
            @click="emit('cancel')"
        >
            Annuler
        </Button>
    </div>
</template>
