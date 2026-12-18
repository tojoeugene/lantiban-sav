<script setup lang="ts">
import { Check, Copy } from '@lucide/vue';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { GeneratedPassword } from '@/types';

// Le mot de passe n'existe que dans cette prop : fermer la fenêtre le fait
// disparaître (INV-4, E01-REQ-18). Rien n'est stocké côté navigateur.
const props = defineProps<{ generated: GeneratedPassword | null }>();

const emit = defineEmits<{ close: [] }>();

const copied = ref(false);

watch(
    () => props.generated,
    () => {
        copied.value = false;
    },
);

async function copy(): Promise<void> {
    if (props.generated === null) {
        return;
    }

    await navigator.clipboard.writeText(props.generated.password);
    copied.value = true;
}
</script>

<template>
    <Dialog
        :open="generated !== null"
        @update:open="(open) => !open && emit('close')"
    >
        <DialogContent class="sm:max-w-[440px]">
            <DialogHeader>
                <DialogTitle>Mot de passe de {{ generated?.userName }}</DialogTitle>
                <DialogDescription>
                    Ce mot de passe ne sera plus affiché. Transmettez-le à
                    l'utilisateur.
                </DialogDescription>
            </DialogHeader>

            <div class="flex items-center gap-2">
                <code
                    class="min-w-0 flex-1 rounded-lg border bg-muted px-3 py-2 font-mono text-[15px] tracking-wide break-all select-all"
                    data-test="generated-password"
                >
                    {{ generated?.password }}
                </code>
                <Button type="button" variant="outline" @click="copy">
                    <component :is="copied ? Check : Copy" />
                    {{ copied ? 'Copié' : 'Copier' }}
                </Button>
            </div>

            <DialogFooter>
                <Button type="button" @click="emit('close')">Fermer</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
