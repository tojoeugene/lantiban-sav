<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Clock,
    MessagesSquare,
    Ticket,
    TriangleAlert,
    UserPlus,
} from '@lucide/vue';
import type { Component } from 'vue';
import { TILE_LABELS, tileAlerts } from '@/lib/dashboard';
import { cn } from '@/lib/utils';
import type { DashboardTile, DashboardTileKey } from '@/types';

// Tuile de chiffre (DESIGN.md) : cliquable vers la liste qui compte les mêmes
// éléments.
defineProps<{
    tile: DashboardTile;
}>();

const icons: Record<DashboardTileKey, Component> = {
    openConversations: MessagesSquare,
    unassignedConversations: UserPlus,
    urgentConversations: TriangleAlert,
    openTickets: Ticket,
    myOpenTickets: Ticket,
    myOverdueTickets: Clock,
    myUrgentTickets: TriangleAlert,
    teamUnassignedTickets: UserPlus,
};
</script>

<template>
    <Link
        :href="tile.url"
        class="block rounded-lg border bg-card px-4 py-3.5 text-card-foreground hover:border-primary focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
        :data-test="`metric-${tile.key}`"
    >
        <span
            class="flex items-center gap-1.5 text-[13px] text-muted-foreground"
        >
            <component
                :is="icons[tile.key]"
                aria-hidden="true"
                class="size-4 shrink-0"
                :stroke-width="1.75"
            />
            {{ TILE_LABELS[tile.key] }}
        </span>
        <span
            :class="
                cn(
                    'mt-1.5 block text-[28px] leading-[1.1] font-semibold tabular-nums',
                    tileAlerts(tile) && 'text-destructive',
                )
            "
            data-test="metric-value"
        >
            {{ tile.count }}
        </span>
    </Link>
</template>
