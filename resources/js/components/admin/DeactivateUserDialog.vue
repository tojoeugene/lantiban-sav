<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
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
import { destroy } from '@/routes/admin/users/activation';
import type { AdminUser } from '@/types';

const props = defineProps<{ user: AdminUser | null }>();

const emit = defineEmits<{ close: [] }>();

const processing = ref(false);

function confirm(): void {
    if (props.user === null) {
        return;
    }

    router.delete(destroy(props.user.id).url, {
        preserveScroll: true,
        onStart: () => {
            processing.value = true;
        },
        onFinish: () => {
            processing.value = false;
        },
        onSuccess: () => emit('close'),
        onError: (errors) => {
            emit('close');
            toast.error(errors.user ?? 'L\'action n\'a pas abouti. Réessayez.');
        },
    });
}
</script>

<template>
    <Dialog :open="user !== null" @update:open="(open) => !open && emit('close')">
        <DialogContent class="sm:max-w-[440px]">
            <DialogHeader>
                <DialogTitle>Désactiver ce compte ?</DialogTitle>
                <DialogDescription>
                    {{ user?.name }} sera déconnecté immédiatement de toutes ses
                    sessions et ne pourra plus se connecter. Ses conversations et
                    tickets restent affectés.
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
                    @click="confirm"
                >
                    <Spinner v-if="processing" />
                    Désactiver
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
