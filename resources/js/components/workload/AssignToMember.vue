<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { WORKLOAD_COPY } from '@/lib/workload';
import { update } from '@/routes/tickets/assignment';

// « Affecter à… » d'un ticket sans responsable (F17, Q69, Q79) : le choix
// affecte aussitôt, et seulement si le ticket est encore libre. Le menu ne garde
// jamais de valeur : après un refus, il dit de nouveau « Affecter à… ».
const props = defineProps<{
    ticket: { id: number; number: string };
    teamId: number;
    members: { id: number; name: string }[];
}>();

const emit = defineEmits<{
    // La ligne va partir : l'appelant replacera le focus.
    sending: [];
    // Refus qui laisse la ligne en place.
    kept: [];
}>();

const busy = ref(false);

function assign(value: unknown): void {
    if (typeof value !== 'string' || value === '') {
        return;
    }

    router.put(
        update(props.ticket.id).url,
        {
            team_id: props.teamId,
            assigned_user_id: Number(value),
            only_if_free: true,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                busy.value = true;
                emit('sending');
            },
            onFinish: () => {
                busy.value = false;
            },
            onError: (errors) => {
                const message = Object.values(errors)[0];

                if (message) {
                    toast.error(message);
                }

                if (!errors.assignment) {
                    emit('kept');
                }
            },
        },
    );
}
</script>

<template>
    <Select model-value="" :disabled="busy" @update:model-value="assign">
        <SelectTrigger
            size="sm"
            class="w-40"
            :aria-label="`${WORKLOAD_COPY.assign} (${ticket.number})`"
            data-test="assign-to-member"
        >
            <SelectValue :placeholder="WORKLOAD_COPY.assign" />
        </SelectTrigger>
        <SelectContent align="end">
            <SelectItem
                v-for="member in members"
                :key="member.id"
                :value="String(member.id)"
            >
                {{ member.name }}
            </SelectItem>
        </SelectContent>
    </Select>
</template>
