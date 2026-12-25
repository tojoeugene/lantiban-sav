<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import CustomerConversations from '@/components/customers/CustomerConversations.vue';
import LinkCustomerDialog from '@/components/customers/LinkCustomerDialog.vue';
import ElementTags from '@/components/tags/ElementTags.vue';
import TicketHistory from '@/components/tickets/TicketHistory.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import { index, show as showCustomer } from '@/routes/customers';
import type {
    CustomerOption,
    CustomersCan,
    ParticipantDetail,
    ParticipantGroup,
    RelatedConversation,
    Tag,
    TicketHistoryEntry,
} from '@/types';

defineProps<{
    participant: ParticipantDetail;
    customers: { id: number; name: string }[];
    groups: ParticipantGroup[];
    conversations: RelatedConversation[] | null;
    can: CustomersCan;
    customerOptions?: CustomerOption[];
    tags: Tag[];
    history: TicketHistoryEntry[];
}>();

const linkOpen = ref(false);
</script>

<template>
    <Head :title="participant.name" />

    <div class="flex-1 overflow-y-auto px-6 pt-5 pb-8">
        <p class="mb-2">
            <Link :href="index()" class="text-primary hover:underline">
                ← Clients
            </Link>
        </p>

        <header class="mb-4 flex items-center gap-3">
            <Avatar class="size-11 shrink-0">
                <AvatarFallback class="bg-muted text-sm font-bold">
                    {{ getInitials(participant.name.replace(/^@/u, '')) }}
                </AvatarFallback>
            </Avatar>
            <div>
                <span
                    class="text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
                >
                    Participant Telegram
                </span>
                <h1
                    class="text-[22px] leading-tight font-semibold tracking-[-0.01em]"
                    data-test="participant-name"
                >
                    {{ participant.name }}
                </h1>
                <ElementTags
                    :key="participant.id"
                    element="participants"
                    :id="participant.id"
                    :tags="tags"
                />
            </div>
        </header>

        <div class="grid items-start gap-4 lg:grid-cols-[1fr_22rem]">
            <div class="flex flex-col gap-4">
                <section class="rounded-lg border bg-card" aria-labelledby="related">
                    <h2
                        id="related"
                        class="border-b px-4 py-3 text-base leading-tight font-semibold"
                    >
                        Conversations associées
                    </h2>
                    <CustomerConversations :conversations="conversations" />
                </section>

                <TicketHistory :entries="history" />
            </div>

            <section class="rounded-lg border bg-card" aria-labelledby="identity">
                <h2
                    id="identity"
                    class="border-b px-4 py-3 text-base leading-tight font-semibold"
                >
                    Identité
                </h2>
                <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1.5 px-4 py-3">
                    <dt class="text-muted-foreground">ID Telegram</dt>
                    <dd class="font-mono text-xs" data-test="telegram-id">
                        {{ participant.telegramId }}
                    </dd>
                    <dt class="text-muted-foreground">Prénom</dt>
                    <dd data-test="first-name">{{ participant.firstName ?? '—' }}</dd>
                    <dt class="text-muted-foreground">Nom</dt>
                    <dd data-test="last-name">{{ participant.lastName ?? '—' }}</dd>
                    <dt class="text-muted-foreground">Utilisateur</dt>
                    <dd data-test="username">
                        <template v-if="participant.username">
                            @{{ participant.username }}
                        </template>
                        <template v-else>—</template>
                    </dd>
                    <dt class="text-muted-foreground">Groupes connus</dt>
                    <dd>
                        <ul v-if="groups.length > 0" data-test="groups">
                            <li v-for="group in groups" :key="group.id">
                                {{ group.title }}
                                <span
                                    v-if="group.left"
                                    class="ml-1 rounded-sm border px-1.5 text-[11px] leading-4 text-muted-foreground"
                                >
                                    Parti
                                </span>
                            </li>
                        </ul>
                        <template v-else>—</template>
                    </dd>
                    <dt class="text-muted-foreground">Client</dt>
                    <dd>
                        <ul v-if="customers.length > 0" data-test="customers">
                            <li v-for="customer in customers" :key="customer.id">
                                <Link
                                    :href="showCustomer(customer.id)"
                                    class="text-primary hover:underline"
                                >
                                    {{ customer.name }}
                                </Link>
                            </li>
                        </ul>
                        <span v-else class="text-muted-foreground" data-test="not-linked">
                            Non lié
                        </span>
                        <Button
                            v-if="can.manage"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="mt-1.5"
                            data-test="link-customer"
                            @click="linkOpen = true"
                        >
                            Lier à un client
                        </Button>
                    </dd>
                </dl>
            </section>
        </div>

        <LinkCustomerDialog
            v-if="can.manage"
            v-model:open="linkOpen"
            :participant-id="participant.id"
            :participant-name="participant.name"
            :options="customerOptions"
        />
    </div>
</template>
