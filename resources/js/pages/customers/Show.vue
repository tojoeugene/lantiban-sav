<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import { ref } from 'vue';
import CustomerConversations from '@/components/customers/CustomerConversations.vue';
import CustomerFormDialog from '@/components/customers/CustomerFormDialog.vue';
import ElementTags from '@/components/tags/ElementTags.vue';
import TicketHistory from '@/components/tickets/TicketHistory.vue';
import TicketRows from '@/components/tickets/TicketRows.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import { index } from '@/routes/customers';
import { destroy as unlink } from '@/routes/customers/identities';
import { show as showParticipant } from '@/routes/participants';
import type {
    CustomerDetail,
    CustomerIdentity,
    CustomersCan,
    RelatedConversation,
    Tag,
    TicketHistoryEntry,
    TicketRow,
} from '@/types';

const props = defineProps<{
    customer: CustomerDetail;
    identities: CustomerIdentity[];
    conversations: RelatedConversation[] | null;
    tickets: TicketRow[];
    can: CustomersCan;
    tags: Tag[];
    history: TicketHistoryEntry[];
}>();

const dialogOpen = ref(false);

// « Délier » agit sans confirmation : le lien se recrée (Q54 §1).
function detach(identity: CustomerIdentity): void {
    router.delete(
        unlink({ customer: props.customer.id, participant: identity.id }).url,
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="customer.name" />

    <div class="flex-1 overflow-y-auto px-6 pt-5 pb-8">
        <p class="mb-2">
            <Link :href="index()" class="text-primary hover:underline">
                ← Clients
            </Link>
        </p>

        <header class="mb-4 flex items-center gap-3">
            <Avatar class="size-11 shrink-0">
                <AvatarFallback class="bg-primary-soft text-sm font-bold text-primary">
                    {{ getInitials(customer.name) }}
                </AvatarFallback>
            </Avatar>
            <div class="min-w-0">
                <h1
                    class="text-[22px] leading-tight font-semibold tracking-[-0.01em]"
                    data-test="customer-name"
                >
                    {{ customer.name }}
                </h1>
                <ElementTags
                    :key="customer.id"
                    element="clients"
                    :id="customer.id"
                    :tags="tags"
                />
            </div>
            <div v-if="can.manage" class="ml-auto">
                <Button
                    variant="outline"
                    data-test="edit-customer"
                    @click="dialogOpen = true"
                >
                    <Pencil />
                    Modifier
                </Button>
            </div>
        </header>

        <div class="grid items-start gap-4 lg:grid-cols-[1fr_22rem]">
            <div class="flex flex-col gap-4">
            <section class="rounded-lg border bg-card" aria-labelledby="related">
                <h2
                    id="related"
                    class="border-b px-4 py-3 text-base leading-tight font-semibold"
                >
                    Conversations liées
                </h2>
                <CustomerConversations :conversations="conversations" />
            </section>

            <section class="rounded-lg border bg-card" aria-labelledby="related-tickets">
                <h2
                    id="related-tickets"
                    class="border-b px-4 py-3 text-base leading-tight font-semibold"
                >
                    Tickets liés
                </h2>
                <p
                    v-if="tickets.length === 0"
                    class="px-4 py-3 text-muted-foreground"
                    data-test="tickets-empty"
                >
                    Aucun ticket dans votre périmètre.
                </p>
                <div v-else data-test="related-tickets">
                    <TicketRows :tickets="tickets" />
                </div>
            </section>

                <TicketHistory :entries="history" />
            </div>

            <div class="flex flex-col gap-4">
                <section class="rounded-lg border bg-card" aria-labelledby="contact">
                    <h2
                        id="contact"
                        class="border-b px-4 py-3 text-base leading-tight font-semibold"
                    >
                        Coordonnées
                    </h2>
                    <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 px-4 py-3">
                        <dt class="text-muted-foreground">E-mail</dt>
                        <dd data-test="customer-email">{{ customer.email ?? '—' }}</dd>
                        <dt class="text-muted-foreground">Téléphone</dt>
                        <dd data-test="customer-phone">{{ customer.phone ?? '—' }}</dd>
                        <dt class="text-muted-foreground">Notes</dt>
                        <dd class="whitespace-pre-wrap" data-test="customer-notes">
                            {{ customer.notes ?? '—' }}
                        </dd>
                    </dl>
                </section>

                <section class="rounded-lg border bg-card" aria-labelledby="identities">
                    <h2
                        id="identities"
                        class="border-b px-4 py-3 text-base leading-tight font-semibold"
                    >
                        Identités Telegram
                    </h2>
                    <p
                        v-if="identities.length === 0"
                        class="px-4 py-3 text-muted-foreground"
                        data-test="no-identity"
                    >
                        Aucune identité liée.
                    </p>
                    <ul v-else data-test="identities">
                        <li
                            v-for="identity in identities"
                            :key="identity.id"
                            class="flex items-center gap-2 border-b px-4 py-2.5 last:border-b-0"
                            data-test="identity"
                        >
                            <span class="min-w-0 flex-1">
                                <Link
                                    :href="showParticipant(identity.id)"
                                    class="block truncate font-semibold text-primary hover:underline"
                                >
                                    {{ identity.name }}
                                </Link>
                                <span class="block text-xs text-muted-foreground">
                                    <template v-if="identity.username">
                                        @{{ identity.username }} ·
                                    </template>
                                    <span class="font-mono">{{ identity.telegramId }}</span>
                                </span>
                            </span>
                            <Button
                                v-if="can.manage"
                                type="button"
                                variant="outline"
                                size="sm"
                                :aria-label="`Délier ${identity.name}`"
                                @click="detach(identity)"
                            >
                                Délier
                            </Button>
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <CustomerFormDialog v-model:open="dialogOpen" :customer="customer" />
    </div>
</template>
