<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ticketStatusOptions } from '@/lib/tickets';
import { update as updateStatus } from '@/routes/tickets/status';
import type { TicketStatus } from '@/types/enums.generated';

// Menu « Statut » du détail (Q57 §2) : le choix s'enregistre aussitôt.
const props = defineProps<{
    ticketId: number;
    status: TicketStatus;
}>();

const page = usePage();
const options = ticketStatusOptions();
const error = computed(() => {
    const message = page.props.errors?.status;

    return typeof message === 'string' ? message : undefined;
});

function change(value: unknown): void {
    if (typeof value !== 'string' || value === props.status) {
        return;
    }

    router.put(
        updateStatus(props.ticketId).url,
        { status: value },
        { preserveScroll: true },
    );
}
</script>

<template>
    <div class="flex flex-col gap-1">
        <Select :model-value="status" @update:model-value="change">
            <SelectTrigger
                class="h-8 w-full"
                aria-label="Statut"
                data-test="ticket-status-menu"
            >
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem
                    v-for="option in options"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </SelectItem>
            </SelectContent>
        </Select>
        <InputError :message="error" />
    </div>
</template>
