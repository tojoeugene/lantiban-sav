<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import TicketStatusBadge from '@/components/tickets/TicketStatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { messageIdsError, messagesToAddLabel } from '@/lib/selection';
import { store } from '@/routes/conversations/tickets/messages';
import type { ConversationTicket } from '@/types';

// « Ajouter à un ticket existant » (Q56 §5) : un choix par ticket visible de
// la conversation, le plus récent présélectionné. L'ajout ne change ni le
// statut, ni l'échéance, ni l'affectation du ticket.
const props = defineProps<{
    open: boolean;
    conversationId: number;
    messageIds: number[];
    tickets: ConversationTicket[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    added: [];
}>();

const form = useForm<{ message_ids: number[] }>({ message_ids: [] });
const ticketId = ref<number | null>(null);
// La liste se recharge en direct : un ticket sorti de la liste n'est plus
// choisi, et aucun autre ne l'est à la place de l'utilisateur.
const available = computed(() =>
    props.tickets.some((ticket) => ticket.id === ticketId.value),
);

watch(
    () => props.open,
    (open) => {
        if (open) {
            form.clearErrors();
            ticketId.value = props.tickets[0]?.id ?? null;
        }
    },
    { immediate: true },
);

function submit(): void {
    if (ticketId.value === null || !available.value) {
        return;
    }

    form
        .transform(() => ({ message_ids: props.messageIds }))
        .post(
            store({ conversation: props.conversationId, ticket: ticketId.value })
                .url,
            {
                preserveScroll: true,
                onSuccess: () => {
                    emit('update:open', false);
                    emit('added');
                },
            },
        );
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-[480px]">
            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Ajouter à un ticket existant</DialogTitle>
                    <DialogDescription data-test="add-description">
                        {{ messagesToAddLabel(messageIds.length) }}
                        Seuls les tickets de cette conversation sont proposés.
                    </DialogDescription>
                </DialogHeader>

                <fieldset class="flex flex-col gap-1" data-test="add-tickets">
                    <legend class="sr-only">Ticket</legend>
                    <label
                        v-for="ticket in tickets"
                        :key="ticket.id"
                        class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 has-[:checked]:border-primary"
                    >
                        <input
                            v-model="ticketId"
                            type="radio"
                            name="ticket"
                            :value="ticket.id"
                            class="accent-primary"
                        />
                        <span class="font-mono text-xs">{{ ticket.number }}</span>
                        <TicketStatusBadge :status="ticket.status" />
                        <span class="min-w-0 flex-1 truncate">{{ ticket.title }}</span>
                    </label>
                </fieldset>
                <InputError :message="messageIdsError(form.errors)" />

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
                        :disabled="form.processing || !available"
                        data-test="add-submit"
                    >
                        <Spinner v-if="form.processing" />
                        Ajouter
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
