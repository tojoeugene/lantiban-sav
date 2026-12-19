<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, useTemplateRef, watch } from 'vue';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import CustomerPicker from '@/components/tickets/CustomerPicker.vue';
import {
    agentAfterTeamChange,
    agentChoices,
    defaultTeamForConversation,
    defaultTeamId,
    NO_AGENT,
    proposedCustomer,
} from '@/lib/tickets';
import { formatFull, formatRelative } from '@/lib/dates';
import { linkedMessagesLabel, messageIdsError } from '@/lib/selection';
import { store as storeFromConversation } from '@/routes/conversations/tickets';
import { store } from '@/routes/tickets';
import type { CustomerOption, ThreadMessage, TicketTeamOption } from '@/types';
import {
    MessageTypeLabels,
    TicketPriority,
    TicketPriorityLabels,
    TicketStatus,
    TicketStatusLabels,
} from '@/types/enums.generated';

const props = defineProps<{
    open: boolean;
    teamOptions: TicketTeamOption[];
    // Fiches proposées par la recherche ; absentes tant que le serveur n'a pas répondu.
    customerOptions: CustomerOption[] | undefined;
    // Ticket créé depuis des messages d'une conversation (Q56 §4) : messages dans l'ordre du fil.
    source?: { conversationId: number; messages: ThreadMessage[]; teamId: number | null };
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    created: [];
}>();

const form = useForm<{
    title: string;
    description: string;
    customer_id: number | null;
    status: TicketStatus;
    priority: TicketPriority;
    team_id: number | null;
    assigned_user_id: number | null;
    due_at: string;
}>({
    title: '',
    description: '',
    customer_id: null,
    status: TicketStatus.New,
    priority: TicketPriority.Normal,
    team_id: null,
    assigned_user_id: null,
    due_at: '',
});

const page = usePage();
const picker = useTemplateRef<InstanceType<typeof CustomerPicker>>('picker');
const customerName = ref<string | null>(null);

const agents = computed(() => agentChoices(props.teamOptions, form.team_id));

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        form.reset();
        form.clearErrors();
        form.team_id = props.source
            ? defaultTeamForConversation(props.teamOptions, props.source.teamId)
            : defaultTeamId(props.teamOptions);
        const proposed = props.source ? proposedCustomer(props.source.messages) : null;

        form.customer_id = proposed?.id ?? null;
        customerName.value = proposed?.name ?? null;
    },
    { immediate: true },
);

// Changer d'équipe remet « Personne en particulier » (Q55 §2).
watch(
    () => form.team_id,
    () => {
        form.assigned_user_id = agentAfterTeamChange();
    },
);

function setTeam(value: unknown): void {
    form.team_id = Number(value);
}

function setAgent(value: unknown): void {
    form.assigned_user_id = value === NO_AGENT ? null : Number(value);
}

function submit(): void {
    const source = props.source;

    form
        .transform((data) =>
            source
                ? { ...data, message_ids: source.messages.map((message) => message.id) }
                : data,
        )
        .post(
            source ? storeFromConversation(source.conversationId).url : store().url,
            {
                preserveScroll: true,
                onSuccess: () => {
                    emit('update:open', false);
                    emit('created');
                },
                // Une erreur de validation recharge la page sans les fiches proposées.
                onError: () => picker.value?.reload(),
            },
        );
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-[560px]">
            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Nouveau ticket</DialogTitle>
                    <DialogDescription v-if="source">
                        Le ticket sera lié aux messages choisis de cette
                        conversation.
                    </DialogDescription>
                    <DialogDescription v-else>
                        Ticket sans conversation. Vous pourrez y lier des
                        messages plus tard depuis une conversation.
                    </DialogDescription>
                </DialogHeader>

                <div v-if="source" class="flex flex-col gap-[5px]" data-test="ticket-source">
                    <p class="text-[13px] font-semibold">
                        {{ linkedMessagesLabel(source.messages.length) }}
                    </p>
                    <ul class="flex max-h-40 flex-col overflow-y-auto rounded-lg border">
                        <li
                            v-for="message in source.messages"
                            :key="message.id"
                            class="flex flex-col border-b px-3 py-1.5 text-[13px] last:border-b-0"
                            data-test="ticket-source-message"
                        >
                            <span class="flex flex-wrap items-baseline gap-x-2">
                                <b>{{ message.author }}</b>
                                <time
                                    :datetime="message.sentAt"
                                    :title="formatFull(message.sentAt, page.props.app.displayTimezone)"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ formatRelative(message.sentAt, page.props.app.displayTimezone) }}
                                </time>
                            </span>
                            <span class="truncate text-muted-foreground">
                                {{ message.content ?? message.notice ?? MessageTypeLabels[message.type] }}
                            </span>
                        </li>
                    </ul>
                    <InputError :message="messageIdsError(form.errors)" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label for="ticket-title" class="text-[13px] font-semibold">
                        Titre *
                    </Label>
                    <Input
                        id="ticket-title"
                        v-model="form.title"
                        autocomplete="off"
                        :aria-invalid="form.errors.title ? true : undefined"
                        data-test="ticket-title"
                    />
                    <InputError :message="form.errors.title" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label for="ticket-description" class="text-[13px] font-semibold">
                        Description
                    </Label>
                    <Textarea
                        id="ticket-description"
                        v-model="form.description"
                        :aria-invalid="form.errors.description ? true : undefined"
                    />
                    <InputError :message="form.errors.description" />
                </div>

                <CustomerPicker
                    ref="picker"
                    v-model:customer-id="form.customer_id"
                    v-model:customer-name="customerName"
                    :customer-options="customerOptions"
                    :active="open"
                    :error="form.errors.customer_id"
                />

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-[5px]">
                        <Label for="ticket-status" class="text-[13px] font-semibold">
                            Statut
                        </Label>
                        <Select v-model="form.status">
                            <SelectTrigger id="ticket-status" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="status in Object.values(TicketStatus)"
                                    :key="status"
                                    :value="status"
                                >
                                    {{ TicketStatusLabels[status] }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="form.errors.status" />
                    </div>

                    <div class="flex flex-col gap-[5px]">
                        <Label for="ticket-priority" class="text-[13px] font-semibold">
                            Priorité
                        </Label>
                        <Select v-model="form.priority">
                            <SelectTrigger id="ticket-priority" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="priority in Object.values(TicketPriority)"
                                    :key="priority"
                                    :value="priority"
                                >
                                    {{ TicketPriorityLabels[priority] }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="form.errors.priority" />
                    </div>

                    <div class="flex flex-col gap-[5px]">
                        <Label for="ticket-team" class="text-[13px] font-semibold">
                            Équipe *
                        </Label>
                        <Select
                            :model-value="form.team_id === null ? undefined : String(form.team_id)"
                            @update:model-value="setTeam"
                        >
                            <SelectTrigger
                                id="ticket-team"
                                class="w-full"
                                :aria-invalid="form.errors.team_id ? true : undefined"
                            >
                                <SelectValue placeholder="Choisir une équipe" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="team in teamOptions"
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
                        <Label for="ticket-agent" class="text-[13px] font-semibold">
                            Agent
                        </Label>
                        <Select
                            :model-value="form.assigned_user_id === null ? NO_AGENT : String(form.assigned_user_id)"
                            @update:model-value="setAgent"
                        >
                            <SelectTrigger id="ticket-agent" class="w-full">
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

                    <div class="flex flex-col gap-[5px]">
                        <Label for="ticket-due" class="text-[13px] font-semibold">
                            Échéance
                        </Label>
                        <Input id="ticket-due" v-model="form.due_at" type="date" />
                        <InputError :message="form.errors.due_at" />
                    </div>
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
                        :disabled="form.processing"
                        data-test="create-ticket"
                    >
                        <Spinner v-if="form.processing" />
                        Créer le ticket
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
