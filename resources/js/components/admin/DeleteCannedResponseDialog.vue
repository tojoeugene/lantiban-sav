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
import { deleteCannedResponseText } from '@/lib/cannedResponses';
import { destroy } from '@/routes/admin/canned-responses';
import type { CannedResponse } from '@/types';

// La suppression se confirme avant toute requête (E05-REQ-42).
const props = defineProps<{ response: CannedResponse | null }>();

const emit = defineEmits<{ close: [] }>();

const processing = ref(false);

function confirm(): void {
    if (props.response === null) {
        return;
    }

    router.delete(destroy(props.response.id).url, {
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
    <Dialog
        :open="response !== null"
        @update:open="(open) => !open && emit('close')"
    >
        <DialogContent class="sm:max-w-[440px]">
            <DialogHeader>
                <DialogTitle>Supprimer cette réponse ?</DialogTitle>
                <DialogDescription
                    class="[overflow-wrap:anywhere]"
                    data-test="delete-canned-response-text"
                >
                    {{
                        response ? deleteCannedResponseText(response.title) : ''
                    }}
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
                    data-test="confirm-delete-canned-response"
                    @click="confirm"
                >
                    <Spinner v-if="processing" />
                    Supprimer
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
