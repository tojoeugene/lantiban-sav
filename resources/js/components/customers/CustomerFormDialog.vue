<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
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
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/customers';
import type { CustomerDetail } from '@/types';

const props = defineProps<{
    open: boolean;
    // null : création ; sinon, modification de cette fiche.
    customer: CustomerDetail | null;
    // Création depuis « Lier à un client » : l'identité liée aussitôt (Q54 §3).
    participantId?: number | null;
    // Nom proposé à la création.
    initialName?: string;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    saved: [];
}>();

const form = useForm({
    name: '',
    email: '',
    phone: '',
    notes: '',
    participant_id: null as number | null,
});

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.name = props.customer?.name ?? props.initialName ?? '';
        form.email = props.customer?.email ?? '';
        form.phone = props.customer?.phone ?? '';
        form.notes = props.customer?.notes ?? '';
        form.participant_id =
            props.customer === null ? (props.participantId ?? null) : null;
    },
    { immediate: true },
);

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            emit('update:open', false);
            emit('saved');
        },
    };

    if (props.customer === null) {
        form.post(store().url, options);
    } else {
        form.put(update(props.customer.id).url, options);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[480px]">
            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>
                        {{ customer === null ? 'Nouveau client' : 'Modifier' }}
                    </DialogTitle>
                    <DialogDescription class="sr-only">
                        Nom, e-mail, téléphone et notes de la fiche client.
                    </DialogDescription>
                </DialogHeader>

                <div class="flex flex-col gap-[5px]">
                    <Label for="customer-name" class="text-[13px] font-semibold">
                        Nom
                    </Label>
                    <Input
                        id="customer-name"
                        v-model="form.name"
                        autocomplete="off"
                        required
                        :aria-invalid="form.errors.name ? true : undefined"
                    />
                    <InputError :message="form.errors.name" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label for="customer-email" class="text-[13px] font-semibold">
                        E-mail (facultatif)
                    </Label>
                    <Input
                        id="customer-email"
                        v-model="form.email"
                        type="email"
                        autocomplete="off"
                        :aria-invalid="form.errors.email ? true : undefined"
                    />
                    <InputError :message="form.errors.email" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label for="customer-phone" class="text-[13px] font-semibold">
                        Téléphone (facultatif)
                    </Label>
                    <Input
                        id="customer-phone"
                        v-model="form.phone"
                        autocomplete="off"
                        :aria-invalid="form.errors.phone ? true : undefined"
                    />
                    <InputError :message="form.errors.phone" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label for="customer-notes" class="text-[13px] font-semibold">
                        Notes (facultatif)
                    </Label>
                    <Textarea
                        id="customer-notes"
                        v-model="form.notes"
                        rows="4"
                        :aria-invalid="form.errors.notes ? true : undefined"
                    />
                    <InputError :message="form.errors.notes" />
                </div>

                <InputError :message="form.errors.participant_id" />

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('update:open', false)"
                    >
                        Annuler
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        {{ customer === null ? 'Créer' : 'Enregistrer' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
