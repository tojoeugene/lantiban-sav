<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import DashboardCard from '@/components/dashboard/DashboardCard.vue';
import TicketTaskRow from '@/components/dashboard/TicketTaskRow.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AssignToMember from '@/components/workload/AssignToMember.vue';
import LoadBar from '@/components/workload/LoadBar.vue';
import { useFocusAfterRemoval } from '@/composables/useFocusAfterRemoval';
import { getInitials } from '@/composables/useInitials';
import { useWorkloadRealtime } from '@/composables/useRealtime';
import {
    assignableMembers,
    highestTotal,
    LOAD_SEGMENTS,
    noTeamText,
    pinnedTeamUrl,
    WORKLOAD_COLUMNS,
    WORKLOAD_COPY,
    WORKLOAD_STATE_LABELS,
    workloadAlert,
} from '@/lib/workload';
import { workload } from '@/routes';
import type { NamedRef, WorkloadMember, WorkloadUnassigned } from '@/types';
import { Permission, RoleNameLabels } from '@/types/enums.generated';

const props = defineProps<{
    teams: NamedRef[];
    team: NamedRef | null;
    members: WorkloadMember[];
    // Nul sans équipe.
    unassigned: WorkloadUnassigned | null;
}>();

const page = usePage();

// Nombres et tickets en direct (AD-5).
useWorkloadRealtime();

const highest = computed(() => highestTotal(props.members));
const choices = computed(() => assignableMembers(props.members));
const emptyText = computed(() =>
    noTeamText(
        page.props.auth.permissions.includes(Permission.WorkloadViewAll),
    ),
);

// L'adresse porte toujours l'équipe affichée, même ouverte par la navigation.
function pinTeam(): void {
    const url = pinnedTeamUrl(page.url, props.team?.id ?? null);

    if (url !== null) {
        router.replace({ url, preserveState: true, preserveScroll: true });
    }
}

onMounted(pinTeam);
watch(() => page.url, pinTeam);

// Un rechargement en direct parti pour une autre équipe, encore en vol,
// écraserait les nombres de celle-ci : même page, même chemin. Au montage aussi,
// car une visite par la navigation recrée la page.
watch(
    () => props.team?.id,
    () => router.cancelAll({ sync: false, prefetch: false }),
    { immediate: true },
);

function chooseTeam(value: unknown): void {
    router.get(
        workload.url(),
        { equipe: Number(value) },
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

// Après une affectation, la ligne et son menu disparaissent : le focus va au
// titre « Tickets non affectés ».
const unassignedCard = ref<InstanceType<typeof DashboardCard> | null>(null);
const takenId = useFocusAfterRemoval(
    () => props.unassigned?.rows,
    () => unassignedCard.value,
);
</script>

<template>
    <Head :title="WORKLOAD_COPY.title" />

    <div class="flex-1 overflow-y-auto px-6 pt-5 pb-8">
        <header class="mb-4 flex flex-wrap items-center gap-3">
            <h1 class="text-[22px] leading-tight font-semibold tracking-[-0.01em]">
                {{ WORKLOAD_COPY.title }}
            </h1>
            <Select
                v-if="team"
                :model-value="String(team.id)"
                @update:model-value="chooseTeam"
            >
                <SelectTrigger
                    size="sm"
                    class="w-52"
                    :aria-label="WORKLOAD_COPY.team"
                    data-test="workload-team"
                >
                    <SelectValue :placeholder="WORKLOAD_COPY.team" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="one in teams"
                        :key="one.id"
                        :value="String(one.id)"
                    >
                        {{ one.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <ul
                v-if="members.length > 0"
                class="ml-auto flex flex-wrap items-center gap-3 text-xs text-muted-foreground"
                aria-hidden="true"
            >
                <li
                    v-for="segment in LOAD_SEGMENTS"
                    :key="segment.key"
                    class="flex items-center gap-1.5"
                >
                    <span class="size-2.5 rounded-sm" :class="segment.class" />
                    {{ segment.label }}
                </li>
            </ul>
        </header>

        <p
            v-if="team === null"
            class="rounded-lg border bg-card px-4 py-10 text-center text-muted-foreground"
            data-test="no-team"
        >
            {{ emptyText }}
        </p>

        <template v-else>
            <p
                v-if="members.length === 0"
                class="mb-4 rounded-lg border bg-card px-4 py-10 text-center text-muted-foreground"
                data-test="no-member"
            >
                {{ WORKLOAD_COPY.noMember }}
            </p>

            <div v-else class="mb-4 overflow-x-auto rounded-lg border bg-card">
                <table class="w-full text-left tabular-nums">
                    <thead class="border-b text-[12.5px] text-muted-foreground">
                        <tr>
                            <th scope="col" class="px-4 py-2 font-semibold">
                                {{ WORKLOAD_COPY.member }}
                            </th>
                            <th
                                v-for="column in WORKLOAD_COLUMNS"
                                :key="column.key"
                                scope="col"
                                class="px-2 py-2 text-center font-semibold"
                            >
                                {{ column.label }}
                            </th>
                            <th scope="col" class="w-1/4 px-4 py-2 font-semibold">
                                {{ WORKLOAD_COPY.load }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="member in members"
                            :key="member.id"
                            data-test="workload-row"
                        >
                            <th scope="row" class="px-4 py-2.5 font-normal">
                                <span class="flex items-center gap-2.5">
                                    <Avatar class="size-8 shrink-0">
                                        <AvatarFallback
                                            class="bg-muted text-xs font-semibold"
                                        >
                                            {{ getInitials(member.name) }}
                                        </AvatarFallback>
                                    </Avatar>
                                    <span class="min-w-0">
                                        <span class="block font-semibold whitespace-nowrap">
                                            {{ member.name }}
                                        </span>
                                        <span class="block text-[12.5px] text-muted-foreground">
                                            {{ RoleNameLabels[member.role] }}
                                        </span>
                                        <span
                                            v-if="member.state"
                                            class="block text-[12.5px] font-semibold text-warning"
                                            data-test="member-state"
                                        >
                                            {{ WORKLOAD_STATE_LABELS[member.state] }}
                                        </span>
                                    </span>
                                </span>
                            </th>
                            <td
                                v-for="column in WORKLOAD_COLUMNS"
                                :key="column.key"
                                class="px-2 py-2.5 text-center"
                                :data-test="`cell-${column.key}`"
                            >
                                <Link
                                    v-if="member.counts[column.key]"
                                    :href="member.counts[column.key]!.url"
                                    class="inline-flex min-h-8 min-w-8 items-center justify-center rounded-sm underline-offset-4 hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                    :class="
                                        workloadAlert(column.key, member.counts[column.key]!.count)
                                            ? 'font-semibold text-destructive'
                                            : member.counts[column.key]!.count === 0
                                              ? 'text-muted-foreground'
                                              : 'text-primary'
                                    "
                                    :aria-label="`${member.name}, ${column.label} : ${member.counts[column.key]!.count}`"
                                >
                                    {{ member.counts[column.key]!.count }}
                                </Link>
                                <span v-else class="text-muted-foreground">
                                    {{ WORKLOAD_COPY.noNumber }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5">
                                <span class="flex items-center gap-2.5">
                                    <LoadBar
                                        class="flex-1"
                                        :counts="{
                                            new: member.counts.new.count,
                                            open: member.counts.open.count,
                                            pending: member.counts.pending.count,
                                        }"
                                        :highest="highest"
                                    />
                                    <Link
                                        :href="member.counts.total.url"
                                        class="inline-flex min-h-8 min-w-8 items-center justify-center rounded-sm font-semibold underline-offset-4 hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                        :aria-label="`${member.name}, ${WORKLOAD_COPY.load} : ${member.counts.total.count}`"
                                        data-test="cell-total"
                                    >
                                        {{ member.counts.total.count }}
                                    </Link>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <DashboardCard
                v-if="unassigned"
                ref="unassignedCard"
                :title="`${WORKLOAD_COPY.unassigned} · ${team.name}`"
                :total="unassigned.total"
                :url="unassigned.url"
                :empty="WORKLOAD_COPY.allAssigned"
                data-test="card-unassigned"
            >
                <TicketTaskRow
                    v-for="ticket in unassigned.rows"
                    :key="ticket.id"
                    :ticket="ticket"
                >
                    <template v-if="unassigned.canAssign" #action>
                        <AssignToMember
                            :ticket="ticket"
                            :team-id="team.id"
                            :members="choices"
                            @sending="takenId = ticket.id"
                            @kept="takenId = null"
                        />
                    </template>
                </TicketTaskRow>
            </DashboardCard>
        </template>
    </div>
</template>
