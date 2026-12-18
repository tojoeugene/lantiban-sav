<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';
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
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/admin/bots/token';
import type { AdminBot } from '@/types';

const props = defineProps<{
    open: boolean;
    bot: AdminBot | null;
}>();

const emit = defineEmits<{ 'update:open': [value: boolean] }>();

const form = useForm({ token: '' });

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
    if (props.bot === null) {
        return;
    }

    form.put(update(props.bot.id).url, {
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
                    <DialogTitle>Remplacer le token</DialogTitle>
                    <DialogDescription>
                        {{ bot?.name }}
                        <template v-if="bot?.username">· @{{ bot.username }}</template>
                    </DialogDescription>
                </DialogHeader>

                <div class="flex flex-col gap-[5px]">
                    <Label for="replace-token" class="text-[13px] font-semibold">
                        Nouveau token
                    </Label>
                    <Input
                        id="replace-token"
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

                <p
                    class="flex items-start gap-2 rounded-lg border bg-warning-soft px-3 py-2 text-[12.5px] text-warning"
                >
                    <TriangleAlert class="mt-px size-4 shrink-0" aria-hidden="true" />
                    <span>
                        L'ancien token est remplacé immédiatement. Le nouveau est
                        chiffré et ne sera plus jamais affiché.
                    </span>
                </p>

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
                        Remplacer
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
