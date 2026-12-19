<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref, useTemplateRef, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import CustomerPicker from '@/components/tickets/CustomerPicker.vue';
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
import { editTicketDefaults } from '@/lib/tickets';
import { update } from '@/routes/tickets';
import type { CustomerOption, TicketDetail } from '@/types';
import { TicketPriority, TicketPriorityLabels } from '@/types/enums.generated';

// Dialogue « Modifier le ticket » (F09, Q57 §1) : le formulaire entier est
// renvoyé, un champ vidé est enregistré vide. Ni statut, ni équipe, ni agent.
const props = defineProps<{
    open: boolean;
    ticket: TicketDetail;
    // Fiches proposées par la recherche ; absentes tant que le serveur n'a pas répondu.
    customerOptions: CustomerOption[] | undefined;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm(editTicketDefaults(props.ticket));
const picker = useTemplateRef<InstanceType<typeof CustomerPicker>>('picker');
const customerName = ref<string | null>(props.ticket.customer?.name ?? null);

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        form.defaults(editTicketDefaults(props.ticket));
        form.reset();
        form.clearErrors();
        customerName.value = props.ticket.customer?.name ?? null;
    },
    { immediate: true },
);

function submit(): void {
    form.put(update(props.ticket.id).url, {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
        // Une erreur de validation recharge la page sans les fiches proposées.
        onError: () => picker.value?.reload(),
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-[560px]">
            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Modifier le ticket</DialogTitle>
                    <DialogDescription>
                        Le statut, l'équipe et le responsable ne se changent
                        pas ici.
                    </DialogDescription>
                </DialogHeader>

                <div class="flex flex-col gap-[5px]">
                    <Label for="edit-ticket-title" class="text-[13px] font-semibold">
                        Titre *
                    </Label>
                    <Input
                        id="edit-ticket-title"
                        v-model="form.title"
                        autocomplete="off"
                        :aria-invalid="form.errors.title ? true : undefined"
                        data-test="edit-ticket-title"
                    />
                    <InputError :message="form.errors.title" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label
                        for="edit-ticket-description"
                        class="text-[13px] font-semibold"
                    >
                        Description
                    </Label>
                    <Textarea
                        id="edit-ticket-description"
                        v-model="form.description"
                        :aria-invalid="form.errors.description ? true : undefined"
                    />
                    <InputError :message="form.errors.description" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-[5px]">
                        <Label
                            for="edit-ticket-priority"
                            class="text-[13px] font-semibold"
                        >
                            Priorité
                        </Label>
                        <Select v-model="form.priority">
                            <SelectTrigger
                                id="edit-ticket-priority"
                                class="w-full"
                                :aria-invalid="form.errors.priority ? true : undefined"
                            >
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
                        <Label for="edit-ticket-due" class="text-[13px] font-semibold">
                            Échéance
                        </Label>
                        <Input
                            id="edit-ticket-due"
                            v-model="form.due_at"
                            type="date"
                            :aria-invalid="form.errors.due_at ? true : undefined"
                            data-test="edit-ticket-due"
                        />
                        <InputError :message="form.errors.due_at" />
                    </div>
                </div>

                <CustomerPicker
                    ref="picker"
                    v-model:customer-id="form.customer_id"
                    v-model:customer-name="customerName"
                    :customer-options="customerOptions"
                    :active="open"
                    :error="form.errors.customer_id"
                />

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
                        data-test="save-ticket"
                    >
                        <Spinner v-if="form.processing" />
                        Enregistrer
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
