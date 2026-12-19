<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { formatFull, formatRelative } from '@/lib/dates';
import type { TicketHistoryEntry } from '@/types';

// « Historique » du ticket (F18, Q57 §7) : les phrases viennent du serveur.
defineProps<{
    entries: TicketHistoryEntry[];
}>();

const page = usePage();
</script>

<template>
    <section class="rounded-lg border bg-card" aria-labelledby="history">
        <h2
            id="history"
            class="border-b px-4 py-3 text-base leading-tight font-semibold"
        >
            Historique
        </h2>
        <ol v-if="entries.length > 0" class="flex flex-col" data-test="ticket-history">
            <li
                v-for="entry in entries"
                :key="entry.id"
                class="flex flex-wrap items-baseline gap-x-1.5 border-b px-4 py-2 last:border-b-0"
                data-test="ticket-history-entry"
            >
                <b v-if="entry.author">{{ entry.author }}</b>
                <span>{{ entry.sentence }}</span>
                <time
                    :datetime="entry.at"
                    :title="formatFull(entry.at, page.props.app.displayTimezone)"
                    class="ml-auto text-xs text-muted-foreground"
                >
                    {{ formatRelative(entry.at, page.props.app.displayTimezone) }}
                </time>
            </li>
        </ol>
        <p v-else class="px-4 py-3 text-muted-foreground" data-test="ticket-history-empty">
            Aucune action enregistrée.
        </p>
    </section>
</template>
