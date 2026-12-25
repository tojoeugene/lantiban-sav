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
    clearedConversationFilters,
    CONVERSATION_LIST_COPY,
    hasConversationFilter,
    prioritySummary,
    togglePriority,
} from '@/lib/conversationList';
import { cn } from '@/lib/utils';
import type {
    ConversationFilterOptions,
    ConversationFilters,
} from '@/types';
import {
    ConversationKind,
    ConversationPriority,
    ConversationPriorityLabels,
    ConversationStatus,
    ConversationStatusLabels,
} from '@/types/enums.generated';

// Puces à bascule + menus Équipe / Agent / Statut / Priorité (EXPERIENCE.md,
// Q68). Le composant ne navigue pas : il annonce les nouveaux filtres, la page
// met l'URL à jour.
const props = defineProps<{
    filters: ConversationFilters;
    options: ConversationFilterOptions;
}>();

const emit = defineEmits<{
    change: [next: ConversationFilters];
    clear: [];
}>();

const ALL = 'all';

const kindChips = [
    { label: 'Toutes', value: null },
    { label: 'Privées', value: ConversationKind.Private },
    { label: 'Groupes', value: ConversationKind.Group },
] as const;

const statuses = Object.values(ConversationStatus);
const priorities = Object.values(ConversationPriority);

// Copie locale : deux priorités cochées de suite s'ajoutent avant la réponse du
// serveur, qui la remplace ensuite.
const current = ref<ConversationFilters>(props.filters);

watch(
    () => props.filters,
    (filters) => (current.value = filters),
);

const hasFilter = computed(() => hasConversationFilter(current.value));

function change(patch: Partial<ConversationFilters>): void {
    current.value = { ...current.value, ...patch };
    emit('change', current.value);
}

function clear(): void {
    // La copie locale aussi : un clic avant la réponse ne doit pas ramener les
    // filtres effacés.
    current.value = clearedConversationFilters();
    emit('clear');
}

function selectedId(value: unknown): number | null {
    return typeof value === 'string' && value !== ALL ? Number(value) : null;
}

function selectedStatus(value: unknown): ConversationStatus | null {
    return statuses.find((status) => status === value) ?? null;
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
                :class="chipClass(current.type === chip.value)"
                :aria-pressed="current.type === chip.value"
                @click="change({ type: chip.value })"
            >
                {{ chip.label }}
            </Button>
            <Button
                type="button"
                variant="outline"
                size="sm"
                :class="chipClass(current.unassigned)"
                :aria-pressed="current.unassigned"
                data-test="filter-unassigned"
                @click="change({ unassigned: !current.unassigned })"
            >
                Non affectées
            </Button>
        </div>

        <div class="flex gap-2">
            <Select
                :model-value="
                    current.teamId === null ? ALL : String(current.teamId)
                "
                @update:model-value="change({ teamId: selectedId($event) })"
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
                    current.agentId === null ? ALL : String(current.agentId)
                "
                @update:model-value="change({ agentId: selectedId($event) })"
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

        <div class="flex gap-2">
            <Select
                :model-value="current.status ?? ALL"
                @update:model-value="
                    change({ status: selectedStatus($event) })
                "
            >
                <SelectTrigger
                    size="sm"
                    class="min-w-0 flex-1"
                    aria-label="Statut"
                    data-test="filter-status"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="ALL">
                        {{ CONVERSATION_LIST_COPY.allStatuses }}
                    </SelectItem>
                    <SelectItem
                        v-for="status in statuses"
                        :key="status"
                        :value="status"
                    >
                        {{ ConversationStatusLabels[status] }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-w-0 flex-1 justify-between"
                        data-test="filter-priority"
                    >
                        {{ prioritySummary(current.priorities) }}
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
                                priorities: togglePriority(
                                    current.priorities,
                                    priority,
                                ),
                            })
                        "
                    >
                        {{ ConversationPriorityLabels[priority] }}
                    </DropdownMenuCheckboxItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <Button
            v-if="hasFilter"
            type="button"
            variant="link"
            size="sm"
            class="h-auto self-start p-0"
            data-test="clear-filters"
            @click="clear"
        >
            Effacer les filtres
        </Button>
    </div>
</template>
