<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useShortcuts } from '@/composables/useShortcuts';
import { availableShortcuts } from '@/lib/shortcuts';

// « Raccourcis clavier » (Q71 §10) : `?` l'ouvre depuis toute page de la coque.
const page = usePage();
const open = ref(false);
const shortcuts = computed(() =>
    availableShortcuts(page.component, page.props),
);

useShortcuts((key, event) => {
    if (key === '?') {
        event.preventDefault();
        open.value = true;
    }
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-[420px]">
            <DialogHeader>
                <DialogTitle>Raccourcis clavier</DialogTitle>
                <DialogDescription class="sr-only">
                    Les raccourcis disponibles sur cette page.
                </DialogDescription>
            </DialogHeader>

            <ul class="flex flex-col gap-2 text-sm" data-test="shortcuts-list">
                <li v-for="shortcut in shortcuts" :key="shortcut.keys">
                    <template
                        v-for="(part, position) in shortcut.keys.split(' ')"
                        :key="position"
                    >
                        <span v-if="part === '+'">+</span>
                        <kbd
                            v-else
                            class="rounded border bg-muted px-1.5 py-0.5 font-mono text-xs"
                        >
                            {{ part }}
                        </kbd>
                        {{ ' ' }}
                    </template>
                    {{ shortcut.label }}
                </li>
            </ul>

            <DialogFooter>
                <Button type="button" @click="open = false">Fermer</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
