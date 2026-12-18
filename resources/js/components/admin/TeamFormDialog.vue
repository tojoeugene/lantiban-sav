<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store, update } from '@/routes/admin/teams';
import type { AdminTeam } from '@/types';

const props = defineProps<{
    open: boolean;
    // null : création ; sinon, modification de cette équipe.
    team: AdminTeam | null;
}>();

const emit = defineEmits<{ 'update:open': [value: boolean] }>();

const form = useForm({ name: '', description: '' });

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.name = props.team?.name ?? '';
        form.description = props.team?.description ?? '';
    },
    { immediate: true },
);

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
    };

    if (props.team === null) {
        form.post(store().url, options);
    } else {
        form.put(update(props.team.id).url, options);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[440px]">
            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>
                        {{ team === null ? 'Nouvelle équipe' : 'Modifier l\'équipe' }}
                    </DialogTitle>
                </DialogHeader>

                <div class="flex flex-col gap-[5px]">
                    <Label for="team-name" class="text-[13px] font-semibold">
                        Nom de l'équipe
                    </Label>
                    <Input
                        id="team-name"
                        v-model="form.name"
                        placeholder="Par exemple : Entrepôt"
                        autocomplete="off"
                        required
                        :aria-invalid="form.errors.name ? true : undefined"
                    />
                    <InputError :message="form.errors.name" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label for="team-description" class="text-[13px] font-semibold">
                        Description (facultatif)
                    </Label>
                    <Input
                        id="team-description"
                        v-model="form.description"
                        autocomplete="off"
                        :aria-invalid="form.errors.description ? true : undefined"
                    />
                    <InputError :message="form.errors.description" />
                </div>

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
                        {{ team === null ? 'Créer' : 'Enregistrer' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
