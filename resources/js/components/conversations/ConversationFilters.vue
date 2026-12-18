<script setup lang="ts">
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type {
    ConversationFilterOptions,
    ConversationFilters,
} from '@/types';
import { ConversationKind } from '@/types/enums.generated';

// Puces à bascule + menus Équipe / Agent (EXPERIENCE.md). Le composant ne
// navigue pas : il annonce le nouveau filtre, la page met l'URL à jour.
const props = defineProps<{
    filters: ConversationFilters;
    options: ConversationFilterOptions;
}>();

const emit = defineEmits<{
    change: [patch: Partial<ConversationFilters>];
    clear: [];
}>();

const ALL = 'all';

const kindChips = [
    { label: 'Toutes', value: null },
    { label: 'Privées', value: ConversationKind.Private },
    { label: 'Groupes', value: ConversationKind.Group },
] as const;

const hasFilter = computed(
    () =>
        props.filters.type !== null ||
        props.filters.teamId !== null ||
        props.filters.agentId !== null ||
        props.filters.unassigned,
);

function selectedId(value: unknown): number | null {
    return typeof value === 'string' && value !== ALL ? Number(value) : null;
}

const chipClass = (pressed: boolean): string =>
    cn(
        'h-7 rounded-full px-3 text-xs',
        pressed && 'border-primary bg-primary-soft text-primary',
    );
</script>

<template>
    <div class="flex flex-col gap-2" data-test="conversation-filters">
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="Type">
            <Button
                v-for="chip in kindChips"
                :key="chip.label"
                type="button"
                variant="outline"
                size="sm"
                :class="chipClass(filters.type === chip.value)"
                :aria-pressed="filters.type === chip.value"
                @click="emit('change', { type: chip.value })"
            >
                {{ chip.label }}
            </Button>
            <Button
                type="button"
                variant="outline"
                size="sm"
                :class="chipClass(filters.unassigned)"
                :aria-pressed="filters.unassigned"
                data-test="filter-unassigned"
                @click="emit('change', { unassigned: !filters.unassigned })"
            >
                Non affectées
            </Button>
        </div>

        <div class="flex gap-2">
            <Select
                :model-value="
                    filters.teamId === null ? ALL : String(filters.teamId)
                "
                @update:model-value="
                    emit('change', { teamId: selectedId($event) })
                "
            >
                <SelectTrigger
                    size="sm"
                    class="min-w-0 flex-1"
                    aria-label="Équipe"
                    data-test="filter-team"
                >
                    <SelectValue placeholder="Équipe" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">Toutes les équipes</SelectItem>
                    <SelectItem
                        v-for="team in options.teams"
                        :key="team.id"
                        :value="String(team.id)"
                    >
                        {{ team.name }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select
                :model-value="
                    filters.agentId === null ? ALL : String(filters.agentId)
                "
                @update:model-value="
                    emit('change', { agentId: selectedId($event) })
                "
            >
                <SelectTrigger
                    size="sm"
                    class="min-w-0 flex-1"
                    aria-label="Agent"
                    data-test="filter-agent"
                >
                    <SelectValue placeholder="Agent" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">Tous les agents</SelectItem>
                    <SelectItem
                        v-for="agent in options.agents"
                        :key="agent.id"
                        :value="String(agent.id)"
                    >
                        {{ agent.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <Button
            v-if="hasFilter"
            type="button"
            variant="link"
            size="sm"
            class="h-auto self-start p-0"
            data-test="clear-filters"
            @click="emit('clear')"
        >
            Effacer les filtres
        </Button>
    </div>
</template>
