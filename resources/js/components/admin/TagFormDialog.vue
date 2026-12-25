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
import { store, update } from '@/routes/admin/tags';
import type { AdminTag } from '@/types';

const props = defineProps<{
    open: boolean;
    // null : création ; sinon, renommage de ce tag.
    tag: AdminTag | null;
}>();

const emit = defineEmits<{ 'update:open': [value: boolean] }>();

const form = useForm({ name: '' });

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.name = props.tag?.name ?? '';
    },
    { immediate: true },
);

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
    };

    if (props.tag === null) {
        form.post(store().url, options);
    } else {
        form.put(update(props.tag.id).url, options);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[440px]">
            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>
                        {{ tag === null ? 'Nouveau tag' : 'Renommer le tag' }}
                    </DialogTitle>
                </DialogHeader>

                <div class="flex flex-col gap-[5px]">
                    <Label for="tag-name" class="text-[13px] font-semibold">
                        Nom
                    </Label>
                    <Input
                        id="tag-name"
                        v-model="form.name"
                        autocomplete="off"
                        required
                        :aria-invalid="form.errors.name ? true : undefined"
                        data-test="tag-name"
                    />
                    <InputError :message="form.errors.name" />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('update:open', false)"
                    >
                        Annuler
                    </Button>
                    <Button type="submit" :disabled="form.processing" data-test="save-tag">
                        <Spinner v-if="form.processing" />
                        {{ tag === null ? 'Créer' : 'Enregistrer' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
