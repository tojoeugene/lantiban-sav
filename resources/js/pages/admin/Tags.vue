<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Pencil, Plus } from '@lucide/vue';
import { ref } from 'vue';
import DeleteTagDialog from '@/components/admin/DeleteTagDialog.vue';
import TagFormDialog from '@/components/admin/TagFormDialog.vue';
import { Button } from '@/components/ui/button';
import { TAG_COPY } from '@/lib/tags';
import type { AdminTag } from '@/types';

defineProps<{ tags: AdminTag[] }>();

const dialogOpen = ref(false);
const edited = ref<AdminTag | null>(null);
const toDelete = ref<AdminTag | null>(null);

function openDialog(tag: AdminTag | null): void {
    edited.value = tag;
    dialogOpen.value = true;
}
</script>

<template>
    <Head title="Tags" />

    <div class="flex-1 overflow-y-auto px-6 pt-5 pb-8">
        <header class="mb-4 flex items-center gap-3">
            <h1 class="text-[22px] leading-tight font-semibold tracking-[-0.01em]">
                Tags
            </h1>
            <div class="ml-auto">
                <Button data-test="new-tag" @click="openDialog(null)">
                    <Plus />
                    Nouveau tag
                </Button>
            </div>
        </header>
        <p class="-mt-2 mb-3.5 text-[12.5px] text-muted-foreground">
            Les agents appliquent les tags existants ; seuls les administrateurs
            et superviseurs les gèrent. Ils ne sont jamais envoyés à Telegram.
        </p>

        <p
            v-if="tags.length === 0"
            class="rounded-lg border bg-card px-4 py-6 text-center text-muted-foreground"
            data-test="no-tags"
        >
            {{ TAG_COPY.empty }}
        </p>
        <div v-else class="overflow-x-auto rounded-lg border bg-card">
            <table class="w-full border-collapse text-left">
                <thead>
                    <tr class="border-b text-[12.5px] text-muted-foreground">
                        <th scope="col" class="px-3.5 py-2.5 font-semibold">Tag</th>
                        <th scope="col" class="px-3.5 py-2.5 font-semibold">Utilisations</th>
                        <th scope="col" class="px-3.5 py-2.5">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="tag in tags"
                        :key="tag.id"
                        class="border-b last:border-b-0"
                        :data-test="`tag-row-${tag.id}`"
                    >
                        <td class="px-3.5 py-2.5">
                            <span
                                class="inline-block rounded-sm border border-dashed px-1.5 text-xs leading-5 [overflow-wrap:anywhere]"
                            >
                                {{ tag.name }}
                            </span>
                        </td>
                        <td class="px-3.5 py-2.5 tabular-nums">{{ tag.uses }}</td>
                        <td class="px-3.5 py-2.5 text-right whitespace-nowrap">
                            <Button
                                variant="outline"
                                size="sm"
                                :aria-label="`Renommer le tag ${tag.name}`"
                                @click="openDialog(tag)"
                            >
                                <Pencil />
                                Renommer
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                class="ml-1 text-destructive"
                                :aria-label="`Supprimer le tag ${tag.name}`"
                                @click="toDelete = tag"
                            >
                                Supprimer
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <TagFormDialog v-model:open="dialogOpen" :tag="edited" />
        <DeleteTagDialog :tag="toDelete" @close="toDelete = null" />
    </div>
</template>
