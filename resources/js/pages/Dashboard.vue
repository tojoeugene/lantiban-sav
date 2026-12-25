<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import PriorityIndicator from '@/components/conversations/PriorityIndicator.vue';
import DashboardCard from '@/components/dashboard/DashboardCard.vue';
import MetricTile from '@/components/dashboard/MetricTile.vue';
import TicketTaskRow from '@/components/dashboard/TicketTaskRow.vue';
import TicketAssignment from '@/components/tickets/TicketAssignment.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { getInitials } from '@/composables/useInitials';
import { useDashboardRealtime } from '@/composables/useRealtime';
import { DASHBOARD_COPY, takenTicketLeft } from '@/lib/dashboard';
import { formatFull } from '@/lib/dates';
import { show as showConversation } from '@/routes/conversations';
import type { DashboardLists, DashboardTile } from '@/types';

const props = defineProps<{
    now: string;
    tiles: DashboardTile[];
    // Nul en lecture seule (Q78).
    lists: DashboardLists | null;
}>();

const page = usePage();
const currentDateTime = computed(() =>
    formatFull(props.now, page.props.app.displayTimezone),
);

// Chiffres et listes en direct (Q68).
useDashboardRealtime();

// Après « M'affecter », la ligne et son bouton disparaissent : le focus, resté
// sans élément, va au titre de la carte. Retenu au clic, car le bouton démonté
// n'annonce plus rien à la réponse.
const unassignedCard = ref<InstanceType<typeof DashboardCard> | null>(null);
const takenId = ref<number | null>(null);

watch(
    () => props.lists?.unassigned?.rows,
    (rows) => {
        if (!takenTicketLeft(takenId.value, rows)) {
            return;
        }

        takenId.value = null;

        const focused = document.activeElement;

        // Un focus déplacé ailleurs entre-temps n'est pas repris.
        if (
            focused === null ||
            focused === document.body ||
            unassignedCard.value?.contains(focused)
        ) {
            unassignedCard.value?.focusTitle();
        }
    },
    { flush: 'post' },
);

// « @andry » : les initiales viennent du premier mot lisible.
function initials(title: string): string {
    return getInitials(title.replace(/^[@#\s]+/u, ''));
}
</script>

<template>
    <Head :title="DASHBOARD_COPY.title" />

    <div class="flex-1 overflow-y-auto px-6 pt-5 pb-8">
        <header class="mb-4">
            <h1 class="text-[22px] leading-tight font-semibold tracking-[-0.01em]">
                {{ DASHBOARD_COPY.title }}
            </h1>
            <p class="mt-1 text-muted-foreground">
                <time :datetime="now" data-test="current-date-time">
                    {{ currentDateTime }}
                </time>
            </p>
        </header>

        <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <MetricTile v-for="tile in tiles" :key="tile.key" :tile="tile" />
        </div>

        <section
            v-if="lists === null"
            class="rounded-lg border bg-card px-4 py-3.5 text-card-foreground"
            data-test="read-only"
        >
            <h2 class="font-semibold">{{ DASHBOARD_COPY.readOnlyTitle }}</h2>
            <p class="mt-1 text-[13px] text-muted-foreground">
                {{ DASHBOARD_COPY.readOnly }}
            </p>
        </section>

        <div v-else class="grid items-start gap-3.5 lg:grid-cols-[3fr_2fr]">
            <div class="min-w-0">
                <DashboardCard
                    v-if="lists.tasks"
                    :title="DASHBOARD_COPY.tasks"
                    :total="lists.tasks.total"
                    :url="lists.tasks.url"
                    :empty="DASHBOARD_COPY.noTask"
                    data-test="card-tasks"
                >
                    <TicketTaskRow
                        v-for="ticket in lists.tasks.rows"
                        :key="ticket.id"
                        :ticket="ticket"
                    />
                </DashboardCard>
            </div>

            <div class="flex min-w-0 flex-col gap-3.5">
                <DashboardCard
                    v-if="lists.conversations"
                    :title="DASHBOARD_COPY.conversations"
                    :total="lists.conversations.total"
                    :url="lists.conversations.url"
                    :empty="DASHBOARD_COPY.noConversation"
                    data-test="card-conversations"
                >
                    <li
                        v-for="conversation in lists.conversations.rows"
                        :key="conversation.id"
                        data-test="dashboard-conversation"
                    >
                        <Link
                            :href="showConversation(conversation.id)"
                            class="flex items-center gap-3 px-4 py-2.5 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
                        >
                            <Avatar class="size-9 shrink-0">
                                <AvatarFallback
                                    class="bg-muted text-xs font-semibold"
                                >
                                    {{ initials(conversation.title) }}
                                </AvatarFallback>
                            </Avatar>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold">
                                    {{ conversation.title }}
                                </span>
                                <span
                                    class="flex flex-wrap items-center gap-x-2 text-[12.5px] text-muted-foreground"
                                >
                                    <PriorityIndicator
                                        :priority="conversation.priority"
                                    />
                                    <span v-if="conversation.team">
                                        · {{ conversation.team.name }}
                                    </span>
                                    <span v-if="conversation.topic">
                                        · {{ conversation.topic }}
                                    </span>
                                </span>
                            </span>
                            <span
                                v-if="conversation.unreadCount > 0"
                                class="min-w-5 rounded-full bg-signal px-1.5 text-center text-xs leading-5 font-semibold text-signal-foreground"
                                :aria-label="`${conversation.unreadCount} non lus`"
                            >
                                {{ conversation.unreadCount }}
                            </span>
                        </Link>
                    </li>
                </DashboardCard>

                <DashboardCard
                    v-if="lists.requests"
                    :title="DASHBOARD_COPY.requests"
                    :total="lists.requests.total"
                    :url="lists.requests.url"
                    :empty="DASHBOARD_COPY.noRequest"
                    data-test="card-requests"
                >
                    <TicketTaskRow
                        v-for="ticket in lists.requests.rows"
                        :key="ticket.id"
                        :ticket="ticket"
                    />
                </DashboardCard>

                <DashboardCard
                    v-if="lists.unassigned"
                    ref="unassignedCard"
                    :title="DASHBOARD_COPY.unassigned"
                    :total="lists.unassigned.total"
                    :url="lists.unassigned.url"
                    :empty="DASHBOARD_COPY.noUnassigned"
                    data-test="card-unassigned"
                >
                    <TicketTaskRow
                        v-for="ticket in lists.unassigned.rows"
                        :key="ticket.id"
                        :ticket="ticket"
                    >
                        <template
                            v-if="lists.unassigned.canSelfAssign"
                            #action
                        >
                            <div @click.capture="takenId = ticket.id">
                                <TicketAssignment
                                    :ticket="ticket"
                                    :can="{ assign: false, selfAssign: true }"
                                    :teams="[]"
                                />
                            </div>
                        </template>
                    </TicketTaskRow>
                </DashboardCard>
            </div>
        </div>
    </div>
</template>
