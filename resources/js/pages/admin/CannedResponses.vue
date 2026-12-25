<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Pencil, Plus } from '@lucide/vue';
import { ref } from 'vue';
import CannedResponseFormDialog from '@/components/admin/CannedResponseFormDialog.vue';
import DeleteCannedResponseDialog from '@/components/admin/DeleteCannedResponseDialog.vue';
import { Button } from '@/components/ui/button';
import { CANNED_COPY } from '@/lib/cannedResponses';
import type { CannedResponse } from '@/types';

defineProps<{ cannedResponses: CannedResponse[] }>();

const dialogOpen = ref(false);
const edited = ref<CannedResponse | null>(null);
const toDelete = ref<CannedResponse | null>(null);

function openDialog(response: CannedResponse | null): void {
    edited.value = response;
    dialogOpen.value = true;
}
</script>

<template>
    <Head title="Réponses prédéfinies" />

    <div class="flex-1 overflow-y-auto px-6 pt-5 pb-8">
        <header class="mb-4 flex items-center gap-3">
            <h1 class="text-[22px] leading-tight font-semibold tracking-[-0.01em]">
                Réponses prédéfinies
            </h1>
            <div class="ml-auto">
                <Button data-test="new-canned-response" @click="openDialog(null)">
                    <Plus />
                    Nouvelle réponse
                </Button>
            </div>
        </header>
        <p class="-mt-2 mb-3.5 text-[12.5px] text-muted-foreground">
            Partagées par toute l'entreprise. Les agents les insèrent dans une
            réponse et les ajustent avant d'envoyer.
        </p>

        <p
            v-if="cannedResponses.length === 0"
            class="rounded-lg border bg-card px-4 py-6 text-center text-muted-foreground"
            data-test="no-canned-responses"
        >
            {{ CANNED_COPY.empty }}
        </p>
        <ul v-else class="grid gap-3 lg:grid-cols-2">
            <li
                v-for="response in cannedResponses"
                :key="response.id"
                class="min-w-0 rounded-lg border bg-card"
                :data-test="`canned-response-${response.id}`"
            >
                <div class="flex items-start gap-2 border-b px-3.5 py-2.5">
                    <h2 class="min-w-0 flex-1 font-semibold [overflow-wrap:anywhere]">
                        {{ response.title }}
                    </h2>
                    <Button
                        variant="outline"
                        size="sm"
                        :aria-label="`Modifier la réponse ${response.title}`"
                        @click="openDialog(response)"
                    >
                        <Pencil />
                        Modifier
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="text-destructive"
                        :aria-label="`Supprimer la réponse ${response.title}`"
                        @click="toDelete = response"
                    >
                        Supprimer
                    </Button>
                </div>
                <!-- `v-text` : l'indentation du gabarit ne doit pas entrer dans le texte préformaté. -->
                <p
                    class="px-3.5 py-2.5 [overflow-wrap:anywhere] whitespace-pre-wrap text-muted-foreground"
                    v-text="response.content"
                />
            </li>
        </ul>

        <CannedResponseFormDialog v-model:open="dialogOpen" :response="edited" />
        <DeleteCannedResponseDialog :response="toDelete" @close="toDelete = null" />
    </div>
</template>
