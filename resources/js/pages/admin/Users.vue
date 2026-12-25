<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { KeyRound, Pencil, Plus, X } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import DeactivateUserDialog from '@/components/admin/DeactivateUserDialog.vue';
import GeneratedPasswordDialog from '@/components/admin/GeneratedPasswordDialog.vue';
import TeamFormDialog from '@/components/admin/TeamFormDialog.vue';
import UserFormDialog from '@/components/admin/UserFormDialog.vue';
import { getInitials } from '@/composables/useInitials';
import { nextTab } from '@/lib/tabs';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { store as reactivate } from '@/routes/admin/users/activation';
import { store as generatePassword } from '@/routes/admin/users/password';
import { destroy as removeMember, store as addMember } from '@/routes/admin/teams/members';
import type {
    AdminTab,
    AdminTeam,
    AdminUser,
    GeneratedPassword,
    RoleOption,
} from '@/types';

const props = defineProps<{
    tab: AdminTab;
    users: AdminUser[];
    teams: AdminTeam[];
    roles: RoleOption[];
}>();

const page = usePage();
const currentUserId = computed(() => page.props.auth.user?.id);

const activeTab = ref<AdminTab>(props.tab);
watch(
    () => props.tab,
    (tab) => {
        activeTab.value = tab;
    },
);

const tabs: { id: AdminTab; label: string }[] = [
    { id: 'users', label: 'Utilisateurs' },
    { id: 'teams', label: 'Équipes' },
];

// Flèches, Début et Fin déplacent la sélection et le focus entre les onglets.
function onTabKeydown(event: KeyboardEvent): void {
    const next = nextTab(
        tabs.map((item) => item.id),
        activeTab.value,
        event.key,
    );

    if (next === null) {
        return;
    }

    event.preventDefault();
    activeTab.value = next;
    void nextTick(() => document.getElementById(`tab-${next}`)?.focus());
}

// --- Mot de passe affiché une seule fois ---------------------------------
const generated = ref<GeneratedPassword | null>(null);
watch(
    () => page.flash?.generatedPassword,
    (value) => {
        if (value) {
            generated.value = { ...value };
        }
    },
    { immediate: true },
);

// --- Dialogues -----------------------------------------------------------
const userDialogOpen = ref(false);
const editedUser = ref<AdminUser | null>(null);
const teamDialogOpen = ref(false);
const editedTeam = ref<AdminTeam | null>(null);
const userToDeactivate = ref<AdminUser | null>(null);

function openUserDialog(user: AdminUser | null): void {
    editedUser.value = user;
    userDialogOpen.value = true;
}

function openTeamDialog(team: AdminTeam | null): void {
    editedTeam.value = team;
    teamDialogOpen.value = true;
}

// --- Actions -------------------------------------------------------------
function newPassword(user: AdminUser): void {
    router.post(generatePassword(user.id).url, {}, { preserveScroll: true });
}

function reactivateUser(user: AdminUser): void {
    router.post(reactivate(user.id).url, {}, { preserveScroll: true });
}

function addToTeam(team: AdminTeam, userId: unknown): void {
    if (typeof userId !== 'string' || userId === '') {
        return;
    }

    router.post(
        addMember({ team: team.id, user: Number(userId) }).url,
        {},
        { preserveScroll: true },
    );
}

function removeFromTeam(team: AdminTeam, userId: number): void {
    router.delete(removeMember({ team: team.id, user: userId }).url, {
        preserveScroll: true,
    });
}

function candidates(team: AdminTeam): AdminUser[] {
    return props.users.filter(
        (user) => user.isActive && !user.teamIds.includes(team.id),
    );
}

function teamNames(user: AdminUser): string {
    return props.teams
        .filter((team) => user.teamIds.includes(team.id))
        .map((team) => team.name)
        .join(', ');
}
</script>

<template>
    <Head title="Équipes et utilisateurs" />

    <div class="flex-1 px-6 pt-5 pb-8">
        <header class="mb-4 flex items-center gap-3">
            <h1 class="text-[22px] leading-tight font-semibold tracking-[-0.01em]">
                Équipes et utilisateurs
            </h1>
            <div class="ml-auto">
                <Button
                    v-if="activeTab === 'users'"
                    data-test="new-user"
                    @click="openUserDialog(null)"
                >
                    <Plus />
                    Nouvel utilisateur
                </Button>
                <Button v-else data-test="new-team" @click="openTeamDialog(null)">
                    <Plus />
                    Nouvelle équipe
                </Button>
            </div>
        </header>

        <div
            class="mb-4 flex gap-1 border-b"
            role="tablist"
            aria-label="Équipes et utilisateurs"
        >
            <button
                v-for="item in tabs"
                :id="`tab-${item.id}`"
                :key="item.id"
                type="button"
                role="tab"
                :aria-selected="activeTab === item.id"
                :aria-controls="
                    activeTab === item.id ? `panel-${item.id}` : undefined
                "
                :tabindex="activeTab === item.id ? 0 : -1"
                class="-mb-px min-h-8 rounded-t-lg border-b-2 px-3.5 py-1.5 text-[13px] font-semibold outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                :class="
                    activeTab === item.id
                        ? 'border-primary bg-primary-soft text-primary'
                        : 'border-transparent text-muted-foreground hover:bg-accent'
                "
                @click="activeTab = item.id"
                @keydown="onTabKeydown"
            >
                {{ item.label }}
            </button>
        </div>

        <section
            v-if="activeTab === 'users'"
            id="panel-users"
            role="tabpanel"
            aria-labelledby="tab-users"
        >
            <div class="overflow-x-auto rounded-lg border bg-card">
                <table class="w-full border-collapse text-left">
                    <thead>
                        <tr class="border-b text-[12.5px] text-muted-foreground">
                            <th scope="col" class="px-3.5 py-2.5 font-semibold">Nom</th>
                            <th scope="col" class="px-3.5 py-2.5 font-semibold">E-mail</th>
                            <th scope="col" class="px-3.5 py-2.5 font-semibold">Rôle</th>
                            <th scope="col" class="px-3.5 py-2.5 font-semibold">Équipes</th>
                            <th scope="col" class="px-3.5 py-2.5 font-semibold">État</th>
                            <th scope="col" class="px-3.5 py-2.5">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="user in users"
                            :key="user.id"
                            class="border-b last:border-b-0"
                            :data-test="`user-row-${user.id}`"
                        >
                            <td class="px-3.5 py-2.5">
                                <span class="inline-flex items-center gap-2">
                                    <span
                                        class="grid size-7 shrink-0 place-items-center rounded-full bg-primary-soft text-[11px] font-bold text-primary"
                                        aria-hidden="true"
                                    >
                                        {{ getInitials(user.name) }}
                                    </span>
                                    <b class="font-semibold">{{ user.name }}</b>
                                </span>
                            </td>
                            <td class="px-3.5 py-2.5">{{ user.email }}</td>
                            <td class="px-3.5 py-2.5">{{ user.roleLabel }}</td>
                            <td class="px-3.5 py-2.5">{{ teamNames(user) || '—' }}</td>
                            <td class="px-3.5 py-2.5">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[12.5px]"
                                    :class="user.isActive ? 'bg-success-soft' : 'bg-muted'"
                                >
                                    <span
                                        class="size-1.5 rounded-full"
                                        :class="user.isActive ? 'bg-success' : 'bg-muted-foreground'"
                                        aria-hidden="true"
                                    />
                                    {{ user.isActive ? 'Actif' : 'Désactivé' }}
                                </span>
                            </td>
                            <td class="px-3.5 py-2.5 text-right whitespace-nowrap">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="openUserDialog(user)"
                                >
                                    <Pencil />
                                    Modifier
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    class="ml-1"
                                    @click="newPassword(user)"
                                >
                                    <KeyRound />
                                    Nouveau mot de passe
                                </Button>
                                <template v-if="user.id !== currentUserId">
                                    <Button
                                        v-if="user.isActive"
                                        variant="outline"
                                        size="sm"
                                        class="ml-1 text-destructive"
                                        @click="userToDeactivate = user"
                                    >
                                        Désactiver
                                    </Button>
                                    <Button
                                        v-else
                                        variant="outline"
                                        size="sm"
                                        class="ml-1"
                                        @click="reactivateUser(user)"
                                    >
                                        Réactiver
                                    </Button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-2.5 text-[12.5px] text-muted-foreground">
                Les droits de chaque rôle sont fixés dans l'application (R17) ;
                il n'y a pas d'écran pour les modifier.
            </p>
        </section>

        <section
            v-else
            id="panel-teams"
            role="tabpanel"
            aria-labelledby="tab-teams"
        >
            <p
                v-if="teams.length === 0"
                class="rounded-lg border bg-card px-4 py-6 text-center text-muted-foreground"
            >
                Aucune équipe pour l'instant.
            </p>
            <div class="grid gap-3 lg:grid-cols-2">
                <article
                    v-for="team in teams"
                    :key="team.id"
                    class="rounded-lg border bg-card"
                    :data-test="`team-card-${team.id}`"
                >
                    <header class="flex items-start gap-2 border-b px-4 py-3">
                        <div class="min-w-0">
                            <h2 class="text-base leading-tight font-semibold">
                                {{ team.name }}
                            </h2>
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ team.members.length }}
                                {{ team.members.length > 1 ? 'membres' : 'membre' }}
                                <template v-if="team.description">
                                    · {{ team.description }}
                                </template>
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            size="sm"
                            class="ml-auto"
                            @click="openTeamDialog(team)"
                        >
                            <Pencil />
                            Modifier
                        </Button>
                    </header>
                    <div class="flex flex-col gap-1.5 px-4 py-3">
                        <div
                            v-for="member in team.members"
                            :key="member.id"
                            class="flex items-center gap-2"
                        >
                            <span
                                class="grid size-7 shrink-0 place-items-center rounded-full bg-primary-soft text-[11px] font-bold text-primary"
                                aria-hidden="true"
                            >
                                {{ getInitials(member.name) }}
                            </span>
                            {{ member.name }}
                            <span class="text-[12.5px] text-muted-foreground">
                                {{ member.roleLabel }}
                            </span>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                class="ml-auto"
                                title="Retirer de l'équipe"
                                :aria-label="`Retirer ${member.name} de l'équipe ${team.name}`"
                                @click="removeFromTeam(team, member.id)"
                            >
                                <X />
                            </Button>
                        </div>
                        <Select
                            v-if="candidates(team).length > 0"
                            model-value=""
                            @update:model-value="addToTeam(team, $event)"
                        >
                            <SelectTrigger
                                class="mt-1.5 w-full"
                                :aria-label="`Ajouter un membre à ${team.name}`"
                            >
                                <SelectValue placeholder="Ajouter un membre…" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="candidate in candidates(team)"
                                    :key="candidate.id"
                                    :value="String(candidate.id)"
                                >
                                    {{ candidate.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </article>
            </div>
        </section>

        <UserFormDialog
            v-model:open="userDialogOpen"
            :user="editedUser"
            :roles="roles"
            :teams="teams"
        />
        <TeamFormDialog v-model:open="teamDialogOpen" :team="editedTeam" />
        <DeactivateUserDialog
            :user="userToDeactivate"
            @close="userToDeactivate = null"
        />
        <GeneratedPasswordDialog
            :generated="generated"
            @close="generated = null"
        />
    </div>
</template>
