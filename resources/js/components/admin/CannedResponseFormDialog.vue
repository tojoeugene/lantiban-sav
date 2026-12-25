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
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/admin/canned-responses';
import type { CannedResponse } from '@/types';

const props = defineProps<{
    open: boolean;
    // null : création ; sinon, modification de cette réponse.
    response: CannedResponse | null;
}>();

const emit = defineEmits<{ 'update:open': [value: boolean] }>();

const form = useForm({ title: '', content: '' });

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.title = props.response?.title ?? '';
        form.content = props.response?.content ?? '';
    },
    { immediate: true },
);

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
    };

    if (props.response === null) {
        form.post(store().url, options);
    } else {
        form.put(update(props.response.id).url, options);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[520px]">
            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            response === null
                                ? 'Nouvelle réponse'
                                : 'Modifier la réponse'
                        }}
                    </DialogTitle>
                </DialogHeader>

                <div class="flex flex-col gap-[5px]">
                    <Label
                        for="canned-response-title"
                        class="text-[13px] font-semibold"
                    >
                        Titre
                    </Label>
                    <Input
                        id="canned-response-title"
                        v-model="form.title"
                        autocomplete="off"
                        required
                        :aria-invalid="form.errors.title ? true : undefined"
                        data-test="canned-response-title"
                    />
                    <InputError :message="form.errors.title" />
                </div>

                <div class="flex min-w-0 flex-col gap-[5px]">
                    <Label
                        for="canned-response-content"
                        class="text-[13px] font-semibold"
                    >
                        Texte
                    </Label>
                    <Textarea
                        id="canned-response-content"
                        v-model="form.content"
                        rows="6"
                        class="max-h-[50vh]"
                        required
                        :aria-invalid="form.errors.content ? true : undefined"
                        data-test="canned-response-content"
                    />
                    <InputError :message="form.errors.content" />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('update:open', false)"
                    >
                        Annuler
                    </Button>
                    <Button
                        type="submit"
                        :disabled="form.processing"
                        data-test="save-canned-response"
                    >
                        <Spinner v-if="form.processing" />
                        Enregistrer
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
