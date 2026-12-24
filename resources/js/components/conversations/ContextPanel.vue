<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import LinkCustomerDialog from '@/components/customers/LinkCustomerDialog.vue';
import TicketStatusBadge from '@/components/tickets/TicketStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { contextCustomerState } from '@/lib/customers';
import { formatFull, formatRelative } from '@/lib/dates';
import { show as showCustomer } from '@/routes/customers';
import { show as showParticipant } from '@/routes/participants';
import { show as showTicket } from '@/routes/tickets';
import type {
    ConversationDetail,
    ConversationHistoryEntry,
    ConversationTicketList,
    CustomerOption,
} from '@/types';

// Panneau de contexte : l'interlocuteur d'une conversation privée et ses
// fiches clients, le bot, le sujet et les membres présents d'un groupe
// (Q44 §4, Q54 §6), puis les tickets visibles de la conversation (Q56 §7) et
// son « Historique » (Q61 §8).
const props = defineProps<{
    conversation: ConversationDetail;
    customerOptions?: CustomerOption[];
    conversationTickets?: ConversationTicketList;
    conversationHistory?: ConversationHistoryEntry[];
}>();

const page = usePage();
const linkOpen = ref(false);

// Lier demande un participant enregistré : sans lui, la fiche n'existe pas.
const customerState = computed(() =>
    contextCustomerState(
        props.conversation.participant?.customers ?? [],
        props.conversation.can.linkCustomer &&
            props.conversation.participant?.id != null,
    ),
);
</script>

<template>
    <aside
        class="w-context shrink-0 overflow-y-auto border-l bg-card px-4 py-4 text-sm"
        aria-label="Contexte"
        data-test="context-panel"
    >
        <template v-if="conversation.participant">
            <h3
                class="mb-2 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
            >
                Participant Telegram
            </h3>
            <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                <dt class="text-muted-foreground">Nom</dt>
                <dd data-test="participant-name">
                    <Link
                        v-if="conversation.participant.id !== null"
                        :href="showParticipant(conversation.participant.id)"
                        class="text-primary hover:underline"
                    >
                        {{ conversation.participant.name }}
                    </Link>
                    <template v-else>
                        {{ conversation.participant.name }}
                    </template>
                </dd>
                <dt class="text-muted-foreground">Utilisateur</dt>
                <dd data-test="participant-username">
                    <template v-if="conversation.participant.username">
                        @{{ conversation.participant.username }}
                    </template>
                    <template v-else>—</template>
                </dd>
                <dt class="text-muted-foreground">ID</dt>
                <dd class="font-mono text-xs" data-test="participant-id">
                    {{ conversation.participant.telegramId }}
                </dd>
            </dl>

            <h3
                class="mt-5 mb-2 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
            >
                Client
            </h3>
            <ul
                v-if="customerState === 'linked'"
                class="flex flex-col gap-1"
                data-test="linked-customers"
            >
                <li
                    v-for="customer in conversation.participant.customers"
                    :key="customer.id"
                >
                    <Link
                        :href="showCustomer(customer.id)"
                        class="text-primary hover:underline"
                    >
                        {{ customer.name }}
                    </Link>
                </li>
            </ul>
            <template v-else-if="customerState === 'link'">
                <p class="mb-2 text-muted-foreground">Aucun client lié.</p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    data-test="link-customer"
                    @click="linkOpen = true"
                >
                    Lier à un client
                </Button>
                <LinkCustomerDialog
                    v-if="conversation.participant.id !== null"
                    v-model:open="linkOpen"
                    :participant-id="conversation.participant.id"
                    :participant-name="conversation.participant.name"
                    :options="customerOptions"
                />
            </template>
            <p v-else class="text-muted-foreground" data-test="no-customer">
                Aucun client lié.
            </p>
        </template>

        <template v-else>
            <h3
                class="mb-2 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
            >
                Groupe
            </h3>
            <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                <dt class="text-muted-foreground">Bot</dt>
                <dd data-test="bot">
                    {{ conversation.bot.name }}
                    <template v-if="conversation.bot.username">
                        · @{{ conversation.bot.username }}
                    </template>
                </dd>
                <template v-if="conversation.topic">
                    <dt class="text-muted-foreground">Sujet</dt>
                    <dd data-test="topic">{{ conversation.topic }}</dd>
                </template>
            </dl>

            <h3
                class="mt-5 mb-2 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
            >
                Membres
            </h3>
            <ul
                v-if="conversation.members && conversation.members.length > 0"
                class="flex flex-col gap-1"
                data-test="members"
            >
                <li v-for="member in conversation.members" :key="member.id">
                    <Link
                        :href="showParticipant(member.id)"
                        class="text-primary hover:underline"
                    >
                        {{ member.name }}
                    </Link>
                    <span
                        v-if="member.username && !member.name.startsWith('@')"
                        class="text-muted-foreground"
                    >
                        @{{ member.username }}
                    </span>
                </li>
            </ul>
            <p v-else class="text-muted-foreground">Aucun membre connu.</p>
        </template>

        <h3
            class="mt-5 mb-2 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
            data-test="panel-tickets-title"
        >
            Tickets de cette conversation ({{ conversationTickets?.total ?? 0 }})
        </h3>
        <ul
            v-if="conversationTickets && conversationTickets.data.length > 0"
            class="flex flex-col gap-2"
            data-test="panel-tickets"
        >
            <li v-for="ticket in conversationTickets.data" :key="ticket.id">
                <Link :href="showTicket(ticket.id)" class="flex flex-col gap-0.5 hover:underline">
                    <span class="flex items-center gap-2">
                        <span class="font-mono text-xs">{{ ticket.number }}</span>
                        <TicketStatusBadge :status="ticket.status" />
                    </span>
                    <span class="truncate text-primary">{{ ticket.title }}</span>
                </Link>
            </li>
        </ul>
        <p v-else class="text-muted-foreground" data-test="panel-no-ticket">
            Aucun ticket.
        </p>

        <h3
            class="mt-5 mb-2 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
        >
            Historique
        </h3>
        <ol
            v-if="conversationHistory && conversationHistory.length > 0"
            class="flex flex-col gap-2"
            data-test="panel-history"
        >
            <li
                v-for="entry in conversationHistory"
                :key="entry.id"
                data-test="panel-history-entry"
            >
                <b v-if="entry.author">{{ entry.author }}</b>
                {{ entry.sentence }}
                <time
                    :datetime="entry.at"
                    :title="formatFull(entry.at, page.props.app.displayTimezone)"
                    class="block text-xs text-muted-foreground"
                >
                    {{ formatRelative(entry.at, page.props.app.displayTimezone) }}
                </time>
            </li>
        </ol>
        <p v-else class="text-muted-foreground" data-test="panel-no-history">
            Aucune action enregistrée.
        </p>
    </aside>
</template>
