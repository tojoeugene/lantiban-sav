<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import CustomerFormDialog from '@/components/customers/CustomerFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/customers/identities';
import type { CustomerOption } from '@/types';

const props = defineProps<{
    open: boolean;
    participantId: number;
    participantName: string;
    // Fiches proposées (Q54 §3) ; absentes tant que le serveur n'a pas répondu.
    options: CustomerOption[] | undefined;
}>();

const emit = defineEmits<{ 'update:open': [value: boolean] }>();

const search = ref('');
const linkingId = ref<number | null>(null);
const creating = ref(false);
const form = useForm({ participant_id: props.participantId });

// Le texte cherché passe par un rechargement partiel de `customerOptions` : ni
// route JSON, ni changement de l'adresse du navigateur.
function loadOptions(): void {
    router.reload({
        only: ['customerOptions'],
        data: { recherche_client: search.value.trim() || undefined },
        preserveUrl: true,
    });
}

const loadOptionsDebounced = useDebounceFn(loadOptions, 250);

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        search.value = '';
        form.clearErrors();
        form.participant_id = props.participantId;
        loadOptions();
    },
    { immediate: true },
);

watch(search, () => {
    if (props.open) {
        void loadOptionsDebounced();
    }
});

function link(customer: CustomerOption): void {
    linkingId.value = customer.id;
    form.participant_id = props.participantId;
    form.post(store(customer.id).url, {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
        // Une erreur de validation recharge la page sans les fiches proposées.
        onError: loadOptions,
        onFinish: () => {
            linkingId.value = null;
        },
    });
}

// Création : le formulaire de fiche, nom pré-rempli avec le texte cherché,
// sinon avec le nom affiché du participant (Q54 §3).
function startCreation(): void {
    creating.value = true;
    emit('update:open', false);
}

function createdName(): string {
    return search.value.trim() || props.participantName;
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[480px]">
            <div class="grid gap-4">
                <DialogHeader>
                    <DialogTitle>Lier à un client</DialogTitle>
                    <DialogDescription class="sr-only">
                        Choisissez une fiche client pour {{ participantName }},
                        ou créez-en une.
                    </DialogDescription>
                </DialogHeader>

                <div class="flex flex-col gap-[5px]">
                    <Label for="customer-search" class="text-[13px] font-semibold">
                        Rechercher un client
                    </Label>
                    <Input
                        id="customer-search"
                        v-model="search"
                        autocomplete="off"
                        data-test="customer-search"
                    />
                </div>

                <InputError :message="form.errors.participant_id" />

                <ul
                    v-if="options && options.length > 0"
                    class="flex max-h-72 flex-col overflow-y-auto rounded-lg border"
                    data-test="customer-options"
                >
                    <li
                        v-for="option in options"
                        :key="option.id"
                        class="flex items-center gap-2 border-b px-3 py-2 last:border-b-0"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-semibold">
                                {{ option.name }}
                            </span>
                            <span
                                v-if="option.email"
                                class="block truncate text-xs text-muted-foreground"
                            >
                                {{ option.email }}
                            </span>
                        </span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="form.processing"
                            :aria-label="`Lier ${option.name}`"
                            @click="link(option)"
                        >
                            <Spinner v-if="linkingId === option.id" />
                            Lier
                        </Button>
                    </li>
                </ul>
                <p
                    v-else-if="options"
                    class="text-[13px] text-muted-foreground"
                    data-test="customer-options-empty"
                >
                    {{
                        search.trim()
                            ? 'Aucun client ne correspond à ce nom.'
                            : 'Aucun client enregistré.'
                    }}
                </p>

                <Button
                    type="button"
                    variant="outline"
                    data-test="create-customer"
                    @click="startCreation"
                >
                    Créer un client
                </Button>
            </div>
        </DialogContent>
    </Dialog>

    <CustomerFormDialog
        v-model:open="creating"
        :customer="null"
        :participant-id="participantId"
        :initial-name="createdName()"
    />
</template>
