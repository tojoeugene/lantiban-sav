<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NO_CUSTOMER_LABEL } from '@/lib/tickets';
import type { CustomerOption } from '@/types';

// Champ « Client » des dialogues de ticket (Q55 §2, Q57 §1) : la fiche choisie,
// une recherche et les fiches proposées. Le texte cherché passe par un
// rechargement partiel de `customerOptions` : ni route JSON, ni changement de
// l'adresse du navigateur (comme « Lier à un client »).
const props = defineProps<{
    // Fiches proposées par la recherche ; absentes tant que le serveur n'a pas répondu.
    customerOptions: CustomerOption[] | undefined;
    // Le dialogue est ouvert : la recherche ne part que dans ce cas.
    active: boolean;
    error?: string;
}>();

const customerId = defineModel<number | null>('customerId', { required: true });
const customerName = defineModel<string | null>('customerName', {
    required: true,
});

const search = ref('');

function reload(): void {
    router.reload({
        only: ['customerOptions'],
        data: { recherche_client: search.value.trim() || undefined },
        preserveUrl: true,
    });
}

const reloadDebounced = useDebounceFn(reload, 250);

watch(
    () => props.active,
    (active) => {
        if (!active) {
            return;
        }

        search.value = '';
        reload();
    },
    { immediate: true },
);

watch(search, () => {
    if (props.active) {
        void reloadDebounced();
    }
});

function choose(customer: CustomerOption | null): void {
    customerId.value = customer?.id ?? null;
    customerName.value = customer?.name ?? null;
}

// Une erreur de validation recharge la page sans les fiches proposées.
defineExpose({ reload });
</script>

<template>
    <div class="flex flex-col gap-[5px]">
        <Label for="ticket-customer-search" class="text-[13px] font-semibold">
            Client
        </Label>
        <p class="text-[13px]" data-test="ticket-customer-choice">
            {{ customerName ?? NO_CUSTOMER_LABEL }}
        </p>
        <Input
            id="ticket-customer-search"
            v-model="search"
            autocomplete="off"
            placeholder="Rechercher un client"
            data-test="ticket-customer-search"
        />
        <ul
            v-if="customerOptions"
            class="flex max-h-40 flex-col overflow-y-auto rounded-lg border"
            data-test="ticket-customer-options"
        >
            <li class="border-b last:border-b-0">
                <button
                    type="button"
                    class="w-full px-3 py-1.5 text-left hover:bg-accent"
                    :aria-pressed="customerId === null"
                    @click="choose(null)"
                >
                    {{ NO_CUSTOMER_LABEL }}
                </button>
            </li>
            <li
                v-for="option in customerOptions"
                :key="option.id"
                class="border-b last:border-b-0"
            >
                <button
                    type="button"
                    class="w-full px-3 py-1.5 text-left hover:bg-accent"
                    :aria-pressed="customerId === option.id"
                    @click="choose(option)"
                >
                    <span class="font-semibold">{{ option.name }}</span>
                    <span
                        v-if="option.email"
                        class="ml-2 text-xs text-muted-foreground"
                    >
                        {{ option.email }}
                    </span>
                </button>
            </li>
        </ul>
        <InputError :message="error" />
    </div>
</template>
