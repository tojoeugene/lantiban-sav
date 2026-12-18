<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
import { store } from '@/routes/admin/bots';
import type { TeamOption } from '@/types';

const props = defineProps<{
    open: boolean;
    teams: TeamOption[];
}>();

const emit = defineEmits<{ 'update:open': [value: boolean] }>();

const form = useForm({
    name: '',
    token: '',
    default_team_id: null as number | null,
});

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);

function submit(): void {
    form.post(store().url, {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
        // Le token n'est jamais conservé dans le formulaire après l'envoi.
        onFinish: () => form.reset('token'),
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[480px]">
            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>Ajouter un bot</DialogTitle>
                    <DialogDescription>
                        Le token est vérifié auprès de Telegram, puis chiffré. Il
                        ne sera plus jamais affiché.
                    </DialogDescription>
                </DialogHeader>

                <div class="flex flex-col gap-[5px]">
                    <Label for="bot-name" class="text-[13px] font-semibold">
                        Nom d'affichage
                    </Label>
                    <Input
                        id="bot-name"
                        v-model="form.name"
                        autocomplete="off"
                        required
                        :aria-invalid="form.errors.name ? true : undefined"
                    />
                    <InputError :message="form.errors.name" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label for="bot-token" class="text-[13px] font-semibold">
                        Token
                    </Label>
                    <Input
                        id="bot-token"
                        v-model="form.token"
                        type="password"
                        autocomplete="new-password"
                        data-1p-ignore
                        data-lpignore="true"
                        placeholder="Collez le token fourni par BotFather"
                        required
                        :aria-invalid="form.errors.token ? true : undefined"
                    />
                    <InputError :message="form.errors.token" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label for="bot-team" class="text-[13px] font-semibold">
                        Équipe par défaut
                    </Label>
                    <Select
                        :model-value="
                            form.default_team_id === null
                                ? ''
                                : String(form.default_team_id)
                        "
                        @update:model-value="form.default_team_id = Number($event)"
                    >
                        <SelectTrigger
                            id="bot-team"
                            class="w-full"
                            :aria-invalid="form.errors.default_team_id ? true : undefined"
                        >
                            <SelectValue placeholder="Choisir une équipe" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="team in teams"
                                :key="team.id"
                                :value="String(team.id)"
                            >
                                {{ team.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <span class="text-[12.5px] text-muted-foreground">
                        Reçoit les nouvelles conversations, sans agent.
                    </span>
                    <InputError :message="form.errors.default_team_id" />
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
                        Ajouter et vérifier
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
