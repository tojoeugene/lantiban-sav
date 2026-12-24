<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { UserCheck, UserPlus } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import AssignConversationDialog from '@/components/conversations/AssignConversationDialog.vue';
import { Button } from '@/components/ui/button';
import { self } from '@/routes/conversations/assignment';
import type { ConversationDetail, TicketTeamOption } from '@/types';

// « M'affecter » et « Affecter » de l'en-tête (F11, Q61, Q70), chacun selon son
// droit, indépendant de celui de fermer. `preserveState` garde les brouillons
// du composeur.
const props = defineProps<{
    conversation: Pick<ConversationDetail, 'id' | 'team' | 'assignee' | 'can'>;
    teams: TicketTeamOption[];
}>();

// « M'affecter » disparaît après la prise : l'appelant replace le focus.
const emit = defineEmits<{
    taken: [];
}>();

const busy = ref(false);
const open = ref(false);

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
            data-test="assign-conversation"
            @click="open = true"
        >
            <UserPlus :stroke-width="1.75" />
            Affecter
        </Button>
        <AssignConversationDialog
            v-model:open="open"
            :conversation="conversation"
            :teams="teams"
        />
    </template>
</template>
