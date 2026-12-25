<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    clearedFilters,
    filtersForTeam,
    hasTicketFilter,
    TICKET_LIST_COPY,
    toggleStatus,
    toggleTicketPriority,
} from '@/lib/ticketList';
import { ticketStatusOptions } from '@/lib/tickets';
import { cn, countedLabel } from '@/lib/utils';
import type { TicketListFilterOptions, TicketListFilters } from '@/types';
import {
    TicketListViewLabels,
    TicketPriority,
    TicketPriorityLabels,
} from '@/types/enums.generated';

// Choix de la vue puis filtres (Q59). Les vues filtrent une seule liste : un
// groupe de boutons à bascule, pas des onglets sans panneaux.
// Le composant ne navigue pas : il annonce
// les nouveaux filtres, la page met l'URL à jour.
const props = defineProps<{
    filters: TicketListFilters;
    options: TicketListFilterOptions;
}>();

const emit = defineEmits<{
    change: [next: TicketListFilters];
}>();

const ALL = 'all';

const statuses = ticketStatusOptions();
const priorities = Object.values(TicketPriority);

// Copie locale : deux choix rapides s'ajoutent avant la réponse du serveur, qui
// la remplace ensuite.
const current = ref<TicketListFilters>(props.filters);

watch(
    () => props.filters,
    (filters) => (current.value = filters),
);

const statusSummary = computed(() =>
    countedLabel('Statut', current.value.statuses.length),
);
const prioritySummary = computed(() =>
    countedLabel(TICKET_LIST_COPY.priority, current.value.priorities.length),
);

function apply(next: TicketListFilters): void {
    current.value = next;
    emit('change', next);
}

function change(patch: Partial<TicketListFilters>): void {
    apply({ ...current.value, ...patch });
}

function selected(value: unknown): string | null {
    return typeof value === 'string' && value !== ALL ? value : null;
}

function selectedId(value: unknown): number | null {
    const id = selected(value);

    return id === null ? null : Number(id);
}

const chipClass = (pressed: boolean): string =>
    cn(
        'h-7 rounded-full px-3 text-xs',
        pressed && 'border-primary bg-primary-soft text-primary',
    );
</script>

<template>
    <div class="mb-4 flex flex-col gap-2" data-test="ticket-filters">
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="Vue">
            <Button
                v-for="view in options.views"
                :key="view"
                type="button"
                variant="outline"
                size="sm"
                :class="chipClass(current.view === view)"
                :aria-pressed="current.view === view"
                :data-test="`view-${view}`"
                @click="change({ view })"
            >
                {{ TicketListViewLabels[view] }}
            </Button>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        data-test="filter-status"
                    >
                        {{ statusSummary }}
                        <ChevronDown />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    <DropdownMenuCheckboxItem
                        v-for="status in statuses"
                        :key="status.value"
                        :model-value="current.statuses.includes(status.value)"
                        @select.prevent
                        @update:model-value="
                            change({
                                statuses: toggleStatus(
                                    current.statuses,
                                    status.value,
                                ),
                            })
                        "
                    >
                        {{ status.label }}
                    </DropdownMenuCheckboxItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        data-test="filter-priority"
                    >
                        {{ prioritySummary }}
                        <ChevronDown />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    <DropdownMenuCheckboxItem
                        v-for="priority in priorities"
                        :key="priority"
                        :model-value="current.priorities.includes(priority)"
                        @select.prevent
                        @update:model-value="
                            change({
                                priorities: toggleTicketPriority(
                                    current.priorities,
                                    priority,
                                ),
                            })
                        "
                    >
                        {{ TicketPriorityLabels[priority] }}
                    </DropdownMenuCheckboxItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <Select
                :model-value="
                    current.teamId === null ? ALL : String(current.teamId)
                "
                @update:model-value="
                    apply(filtersForTeam(current, selectedId($event)))
                "
            >
                <SelectTrigger
                    size="sm"
                    class="w-44"
                    aria-label="Équipe"
                    data-test="filter-team"
                >
                    <SelectValue placeholder="Équipe" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">
                        {{ TICKET_LIST_COPY.allTeams }}
                    </SelectItem>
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
                    current.agentId === null ? ALL : String(current.agentId)
                "
                @update:model-value="change({ agentId: selectedId($event) })"
            >
                <SelectTrigger
                    size="sm"
                    class="w-44"
                    aria-label="Agent"
                    data-test="filter-agent"
                >
                    <SelectValue placeholder="Agent" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">
                        {{ TICKET_LIST_COPY.allAgents }}
                    </SelectItem>
                    <SelectItem
                        v-for="agent in options.agents"
                        :key="agent.id"
                        :value="String(agent.id)"
                    >
                        {{ agent.name }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Button
                type="button"
                variant="outline"
                size="sm"
                :class="chipClass(current.overdue)"
                :aria-pressed="current.overdue"
                data-test="filter-overdue"
                @click="change({ overdue: !current.overdue })"
            >
                {{ TICKET_LIST_COPY.overdue }}
            </Button>

            <Button
                v-if="hasTicketFilter(current)"
                type="button"
                variant="link"
                size="sm"
                class="h-auto p-0"
                data-test="clear-filters"
                @click="apply(clearedFilters(current))"
            >
                {{ TICKET_LIST_COPY.clear }}
            </Button>
        </div>
    </div>
</template>
