<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import {
    initialAssignment,
    unavailableAssigneeText,
    withTeam,
} from '@/lib/assignments';
import type { InitialAssignment } from '@/lib/assignments';
import { agentChoices, NO_AGENT } from '@/lib/tickets';
import { update } from '@/routes/conversations/assignment';
import type { ConversationDetail, TicketTeamOption } from '@/types';

// Dialogue « Affecter la conversation » (F11, Q61, Q70) : Équipe puis Agent.
// L'ouverture relit les équipes et la conversation puis pose les valeurs, une
// seule fois : des options périmées ne retirent pas un agent sans le dire, et un
// rechargement du temps réel n'efface pas un choix en cours.
const props = defineProps<{
    open: boolean;
    conversation: Pick<ConversationDetail, 'id' | 'team' | 'assignee'>;
    teams: TicketTeamOption[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm<{
    team_id: number | null;
    assigned_user_id: number | null;
}>({
    team_id: null,
    assigned_user_id: null,
});

const initial = ref<InitialAssignment | null>(null);
// Faux tant que la relecture de l'ouverture en cours n'a pas abouti.
const ready = ref(false);
let opening = 0;
const agents = computed(() => agentChoices(props.teams, form.team_id));

// Le message ne vaut que pour l'équipe présélectionnée.
const unavailable = computed(() =>
    initial.value?.unavailable && form.team_id === initial.value.teamId
        ? unavailableAssigneeText(initial.value.unavailable)
        : null,
);

watch(
    () => props.open,
    (open) => {
        const current = ++opening;

        ready.value = false;

        if (!open) {
            return;
        }

        form.reset();
        form.clearErrors();
        initial.value = null;
        router.reload({
            only: ['assignmentTeams', 'conversation'],
            onSuccess: async () => {
                // Les props du dialogue suivent la page au rendu suivant.
                await nextTick();

                if (current !== opening) {
                    return;
                }

                initial.value = initialAssignment(props.conversation, props.teams);
                form.team_id = initial.value.teamId;
                form.assigned_user_id = initial.value.agentId;
                ready.value = true;
            },
        });
    },
    { immediate: true },
);

function setTeam(value: unknown): void {
    const next = withTeam(
        { teamId: form.team_id, agentId: form.assigned_user_id },
        Number(value),
    );

    form.team_id = next.teamId;
    form.assigned_user_id = next.agentId;
}

function setAgent(value: unknown): void {
    form.assigned_user_id = value === NO_AGENT ? null : Number(value);
}

function submit(): void {
    form.put(update(props.conversation.id).url, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => emit('update:open', false),
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-[420px]">
            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Affecter la conversation</DialogTitle>
                    <DialogDescription class="sr-only">
                        Choisissez l'équipe puis l'agent responsables.
                    </DialogDescription>
                </DialogHeader>

                <p
                    v-if="unavailable"
                    id="assignment-unavailable"
                    class="text-sm text-warning"
                    data-test="assignee-unavailable"
                >
                    {{ unavailable }}
                </p>

                <div class="flex flex-col gap-[5px]">
                    <Label for="assignment-team" class="text-[13px] font-semibold">
                        Équipe
                    </Label>
                    <Select
                        :model-value="form.team_id === null ? undefined : String(form.team_id)"
                        :disabled="!ready"
                        @update:model-value="setTeam"
                    >
                        <SelectTrigger
                            id="assignment-team"
                            class="w-full"
                            :aria-invalid="form.errors.team_id ? true : undefined"
                            data-test="assignment-team"
                        >
                            <SelectValue placeholder="Choisir une équipe" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="team in teams"
                                :key="team.id"
                                :value="String(team.id)"
                            >
                                {{ team.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="form.errors.team_id" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label for="assignment-agent" class="text-[13px] font-semibold">
                        Agent
                    </Label>
                    <Select
                        :model-value="form.assigned_user_id === null ? NO_AGENT : String(form.assigned_user_id)"
                        :disabled="!ready"
                        @update:model-value="setAgent"
                    >
                        <SelectTrigger
                            id="assignment-agent"
                            class="w-full"
                            :aria-invalid="form.errors.assigned_user_id ? true : undefined"
                            :aria-describedby="unavailable ? 'assignment-unavailable' : undefined"
                            data-test="assignment-agent"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="agent in agents"
                                :key="agent.value"
                                :value="agent.value"
                            >
                                {{ agent.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="form.errors.assigned_user_id" />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('update:open', false)"
                    >
                        Annuler
                    </Button>
                    <Button
                        type="submit"
                        :disabled="!ready || form.processing"
                        data-test="save-assignment"
                    >
                        <Spinner v-if="form.processing" />
                        Enregistrer
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
