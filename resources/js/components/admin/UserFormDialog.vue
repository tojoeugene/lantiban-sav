<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { store, update } from '@/routes/admin/users';
import type { AdminTeam, AdminUser, RoleOption } from '@/types';
import { RoleName } from '@/types/enums.generated';

const props = defineProps<{
    open: boolean;
    // null : création ; sinon, modification de ce compte.
    user: AdminUser | null;
    roles: RoleOption[];
    teams: AdminTeam[];
}>();

const emit = defineEmits<{ 'update:open': [value: boolean] }>();

const form = useForm({
    name: '',
    email: '',
    role: RoleName.Agent as string,
    team_ids: [] as number[],
});

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.name = props.user?.name ?? '';
        form.email = props.user?.email ?? '';
        form.role = props.user?.role ?? RoleName.Agent;
        form.team_ids = [...(props.user?.teamIds ?? [])];
    },
    { immediate: true },
);

// Les erreurs des cases à cocher arrivent sous `team_ids` ou `team_ids.0`, `team_ids.1`…
const teamError = computed(
    () =>
        Object.entries(form.errors).find(
            ([key]) => key === 'team_ids' || key.startsWith('team_ids.'),
        )?.[1],
);

function toggleTeam(teamId: number, checked: boolean | 'indeterminate'): void {
    form.team_ids = checked === true
        ? [...form.team_ids.filter((id) => id !== teamId), teamId]
        : form.team_ids.filter((id) => id !== teamId);
}

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
    };

    if (props.user === null) {
        form.post(store().url, options);
    } else {
        form.put(update(props.user.id).url, options);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[520px]">
            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>
                        {{ user === null ? 'Nouvel utilisateur' : 'Modifier l\'utilisateur' }}
                    </DialogTitle>
                    <DialogDescription v-if="user === null">
                        Un mot de passe est généré à la création : il ne sera
                        affiché qu'une fois.
                    </DialogDescription>
                    <DialogDescription v-else class="sr-only">
                        Nom, adresse e-mail, rôle et équipes du compte.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-[5px]">
                        <Label for="user-name" class="text-[13px] font-semibold">
                            Nom complet
                        </Label>
                        <Input
                            id="user-name"
                            v-model="form.name"
                            autocomplete="off"
                            required
                            :aria-invalid="form.errors.name ? true : undefined"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="flex flex-col gap-[5px]">
                        <Label for="user-email" class="text-[13px] font-semibold">
                            Adresse e-mail
                        </Label>
                        <Input
                            id="user-email"
                            v-model="form.email"
                            type="email"
                            autocomplete="off"
                            required
                            :aria-invalid="form.errors.email ? true : undefined"
                        />
                        <InputError :message="form.errors.email" />
                    </div>
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label for="user-role" class="text-[13px] font-semibold">
                        Rôle
                    </Label>
                    <Select v-model="form.role">
                        <SelectTrigger
                            id="user-role"
                            class="w-full"
                            :aria-invalid="form.errors.role ? true : undefined"
                        >
                            <SelectValue placeholder="Choisir un rôle" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="role in roles"
                                :key="role.value"
                                :value="role.value"
                            >
                                {{ role.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <span class="text-[12.5px] text-muted-foreground">
                        Intervenant : tickets seulement, sans accès aux
                        conversations.
                    </span>
                    <InputError :message="form.errors.role" />
                </div>

                <fieldset class="flex flex-col gap-[5px]">
                    <legend class="mb-1 text-[13px] font-semibold">Équipes</legend>
                    <p
                        v-if="teams.length === 0"
                        class="text-[12.5px] text-muted-foreground"
                    >
                        Aucune équipe. Créez-en une dans l'onglet « Équipes ».
                    </p>
                    <div class="flex flex-wrap gap-x-4 gap-y-2">
                        <div
                            v-for="team in teams"
                            :key="team.id"
                            class="flex items-center gap-2"
                        >
                            <Checkbox
                                :id="`user-team-${team.id}`"
                                :model-value="form.team_ids.includes(team.id)"
                                @update:model-value="toggleTeam(team.id, $event)"
                            />
                            <Label :for="`user-team-${team.id}`" class="font-normal">
                                {{ team.name }}
                            </Label>
                        </div>
                    </div>
                    <InputError :message="teamError" />
                </fieldset>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('update:open', false)"
                    >
                        Annuler
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        {{ user === null ? 'Créer le compte' : 'Enregistrer' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
