<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { UserCheck, UserPlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import AssignDialog from '@/components/assignments/AssignDialog.vue';
import { Button } from '@/components/ui/button';
import {
    ticketAssignLabels,
    unavailableTicketAssigneeText,
} from '@/lib/assignments';
import { canOpenAssignment } from '@/lib/shortcuts';
import { self, update } from '@/routes/tickets/assignment';
import type { TicketDetail, TicketDetailCan, TicketTeamOption } from '@/types';

// « M'affecter » et « Affecter » / « Réaffecter » de l'en-tête du ticket (F11,
// Q61, Q71), chacun selon son droit, indépendant de celui de modifier.
// `preserveState` garde le brouillon de commentaire.
const props = defineProps<{
    ticket: Pick<TicketDetail, 'id' | 'team' | 'assignee'>;
    can: Pick<TicketDetailCan, 'assign' | 'selfAssign'>;
    teams: TicketTeamOption[];
}>();

// « M'affecter » disparaît après la prise, la sienne ou celle d'un collègue
// (refus) : l'appelant replace le focus.
const emit = defineEmits<{
    taken: [];
}>();

const busy = ref(false);
const open = ref(false);
const labels = computed(() => ticketAssignLabels(props.ticket.assignee));

// Raccourci `A` : sans effet sans le droit d'affecter (Q71 §9).
defineExpose({
    openAssignment: () => {
        if (canOpenAssignment(props.can)) {
            open.value = true;
        }
    },
});

function take(): void {
    router.post(
        self(props.ticket.id).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                busy.value = true;
            },
            onFinish: () => {
                busy.value = false;
            },
            onSuccess: () => emit('taken'),
            onError: (errors) => {
                if (errors.assignment) {
                    toast.error(errors.assignment);
                    emit('taken');
                }
            },
        },
    );
}
</script>

<template>
    <Button
        v-if="can.selfAssign"
        type="button"
        variant="outline"
        :disabled="busy"
        data-test="self-assign"
        @click="take"
    >
        <UserCheck :stroke-width="1.75" />
        M'affecter
    </Button>
    <template v-if="can.assign">
        <Button
            type="button"
            variant="outline"
            :title="`${labels.button} ( A )`"
            data-test="assign-ticket"
            @click="open = true"
        >
            <UserPlus :stroke-width="1.75" />
            {{ labels.button }}
        </Button>
        <AssignDialog
            v-model:open="open"
            :title="labels.title"
            :current="ticket"
            :teams="teams"
            :url="update(ticket.id).url"
            :reload-only="['assignmentTeams', 'ticket', 'can']"
            :unavailable-text="unavailableTicketAssigneeText"
        />
    </template>
</template>
