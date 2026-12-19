<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import ConversationListPagination from '@/components/conversations/ConversationListPagination.vue';
import CustomerFormDialog from '@/components/customers/CustomerFormDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, show } from '@/routes/customers';
import type { CustomerList, CustomersCan } from '@/types';

const props = defineProps<{
    customers: CustomerList;
    filters: { nom: string | null };
    can: CustomersCan;
}>();

const name = ref(props.filters.nom ?? '');
const dialogOpen = ref(false);

// Le filtre vit dans l'adresse (`?nom=`) : partageable, et la page repart de 1.
function applyFilter(): void {
    const value = name.value.trim();

    router.get(
        index.url(),
        value === '' ? {} : { nom: value },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const applyFilterDebounced = useDebounceFn(applyFilter, 250);

function clearFilter(): void {
    name.value = '';
    applyFilter();
}
</script>

<template>
    <Head title="Clients" />

    <div class="flex-1 overflow-y-auto px-6 pt-5 pb-8">
        <header class="mb-4 flex items-center gap-3">
            <h1 class="text-[22px] leading-tight font-semibold tracking-[-0.01em]">
                Clients
            </h1>
            <div v-if="can.manage" class="ml-auto">
                <Button data-test="new-customer" @click="dialogOpen = true">
                    <Plus />
                    Nouveau client
                </Button>
            </div>
        </header>

        <div class="mb-3 flex max-w-sm flex-col gap-[5px]">
            <Label for="customer-filter" class="text-[13px] font-semibold">
                Nom
            </Label>
            <Input
                id="customer-filter"
                v-model="name"
                autocomplete="off"
                data-test="customer-filter"
                @input="applyFilterDebounced"
            />
        </div>

        <div
            v-if="customers.data.length === 0"
            class="flex flex-col items-center gap-2 rounded-lg border bg-card px-4 py-10 text-center text-muted-foreground"
            data-test="empty-customers"
        >
            <template v-if="filters.nom">
                <p class="font-medium text-foreground">
                    Aucun client ne correspond à ce nom.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="clearFilter"
                >
                    Effacer le filtre
                </Button>
            </template>
            <p v-else class="font-medium text-foreground">
                Aucun client enregistré.
            </p>
        </div>

        <div v-else class="overflow-hidden rounded-lg border bg-card">
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left">
                    <thead>
                        <tr class="border-b text-[12.5px] text-muted-foreground">
                            <th scope="col" class="px-3.5 py-2.5 font-semibold">Nom</th>
                            <th scope="col" class="px-3.5 py-2.5 font-semibold">E-mail</th>
                            <th scope="col" class="px-3.5 py-2.5 font-semibold">Téléphone</th>
                            <th scope="col" class="px-3.5 py-2.5 text-right font-semibold">
                                Identités liées
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="customer in customers.data"
                            :key="customer.id"
                            class="border-b last:border-b-0 hover:bg-accent"
                            data-test="customer-row"
                        >
                            <td class="px-3.5 py-2.5">
                                <Link
                                    :href="show(customer.id)"
                                    class="font-semibold text-primary hover:underline"
                                >
                                    {{ customer.name }}
                                </Link>
                            </td>
                            <td class="px-3.5 py-2.5">{{ customer.email ?? '—' }}</td>
                            <td class="px-3.5 py-2.5">{{ customer.phone ?? '—' }}</td>
                            <td class="px-3.5 py-2.5 text-right tabular-nums">
                                {{ customer.identitiesCount }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <ConversationListPagination
                :pagination="customers.pagination"
                label="Pagination des clients"
            />
        </div>

        <CustomerFormDialog v-model:open="dialogOpen" :customer="null" />
    </div>
</template>
