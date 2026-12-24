<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { UserCheck, UserPlus } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import AssignDialog from '@/components/assignments/AssignDialog.vue';
import { Button } from '@/components/ui/button';
import { unavailableAssigneeText } from '@/lib/assignments';
import { canOpenAssignment } from '@/lib/shortcuts';
import { self, update } from '@/routes/conversations/assignment';
import type { ConversationDetail, TicketTeamOption } from '@/types';

// « M'affecter » et « Affecter » de l'en-tête (F11, Q61, Q70), chacun selon son
// droit, indépendant de celui de fermer. `preserveState` garde les brouillons
// du composeur.
const props = defineProps<{
    conversation: Pick<ConversationDetail, 'id' | 'team' | 'assignee' | 'can'>;
    teams: TicketTeamOption[];
}>();

// « M'affecter » disparaît après la prise, la sienne ou celle d'un collègue
// (refus) : l'appelant replace le focus.
const emit = defineEmits<{
    taken: [];
}>();

const busy = ref(false);
const open = ref(false);

// Raccourci `A` : sans effet sans le droit d'affecter (Q71 §9).
defineExpose({
    openAssignment: () => {
        if (canOpenAssignment(props.conversation.can)) {
            open.value = true;
        }
    },
});

function take(): void {
    router.post(
        self(props.conversation.id).url,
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
        v-if="conversation.can.selfAssign"
        type="button"
        variant="outline"
        size="sm"
        :disabled="busy"
        data-test="self-assign"
        @click="take"
    >
        <UserCheck :stroke-width="1.75" />
        M'affecter
    </Button>
    <template v-if="conversation.can.assign">
        <Button
            type="button"
            variant="outline"
            size="sm"
            title="Affecter ( A )"
            data-test="assign-conversation"
            @click="open = true"
        >
            <UserPlus :stroke-width="1.75" />
            Affecter
        </Button>
        <AssignDialog
            v-model:open="open"
            title="Affecter la conversation"
            :current="conversation"
            :teams="teams"
            :url="update(conversation.id).url"
            :reload-only="['assignmentTeams', 'conversation']"
            :unavailable-text="unavailableAssigneeText"
        />
    </template>
</template>
