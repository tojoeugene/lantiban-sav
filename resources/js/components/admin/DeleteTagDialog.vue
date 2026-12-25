<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { deleteTagText } from '@/lib/tags';
import { destroy } from '@/routes/admin/tags';
import type { AdminTag } from '@/types';

// Seule confirmation des tags : la suppression les retire partout (Q66).
const props = defineProps<{ tag: AdminTag | null }>();

const emit = defineEmits<{ close: [] }>();

const processing = ref(false);

function confirm(): void {
    if (props.tag === null) {
        return;
    }

    router.delete(destroy(props.tag.id).url, {
        preserveScroll: true,
        onStart: () => {
            processing.value = true;
        },
        onFinish: () => {
            processing.value = false;
        },
        onSuccess: () => emit('close'),
    });
}
</script>

<template>
    <Dialog :open="tag !== null" @update:open="(open) => !open && emit('close')">
        <DialogContent class="sm:max-w-[440px]">
            <DialogHeader>
                <DialogTitle>Supprimer ce tag ?</DialogTitle>
                <DialogDescription class="[overflow-wrap:anywhere]" data-test="delete-tag-text">
                    {{ tag ? deleteTagText(tag.name, tag.uses) : '' }}
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button type="button" variant="outline" @click="emit('close')">
                    Annuler
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="processing"
                    data-test="confirm-delete-tag"
                    @click="confirm"
                >
                    <Spinner v-if="processing" />
                    Supprimer
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
