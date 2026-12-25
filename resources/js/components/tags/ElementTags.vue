<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Plus, Tag as TagIcon, X } from '@lucide/vue';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { toast } from 'vue-sonner';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { availableTags, TAG_COPY, tagError, tagMenuEmptyText } from '@/lib/tags';
import { destroy, store } from '@/routes/elements/tags';
import type { Tag, TagElement } from '@/types';
import { Permission } from '@/types/enums.generated';

// Tags d'une conversation, d'un ticket, d'un client ou d'un participant (F13,
// Q66). Le serveur ne montre la page qu'à qui voit l'élément : ici, seule la
// permission décide des boutons. Le parent donne une clé par élément.
const props = defineProps<{
    element: TagElement;
    id: number;
    tags: Tag[];
}>();

const page = usePage();
const canApply = computed(() =>
    page.props.auth.permissions.includes(Permission.TagsApply),
);
const canManage = computed(() =>
    page.props.auth.permissions.includes(Permission.TagsManage),
);

const open = ref(false);
const addButton = useTemplateRef<HTMLButtonElement>('addButton');
// Choix du menu, lus à l'ouverture ; une visite complète les retire.
const options = computed(() => page.props.tagOptions);
const available = computed(() => availableTags(options.value ?? [], props.tags));
const emptyText = computed(() => tagMenuEmptyText(options.value ?? [], props.tags));

function load(): void {
    router.reload({ only: ['tagOptions'], preserveErrors: true });
}

watch(open, (isOpen) => {
    if (isOpen) {
        load();
    }
});

watch(options, (next) => {
    if (open.value && next === undefined) {
        load();
    }
});

const visit = {
    preserveScroll: true,
    preserveState: true,
    // N'annule ni une réponse en cours d'envoi ni un autre changement de tag.
    async: true,
    onError: (errors: Record<string, string>) => {
        toast.error(tagError(errors));
    },
};

function add(tag: Tag): void {
    router.post(
        store({ element: props.element, id: props.id }).url,
        { tag_id: tag.id },
        visit,
    );
}

function remove(tag: Tag): void {
    router.delete(
        destroy({ element: props.element, id: props.id, tag: tag.id }).url,
        {
            ...visit,
            // Le bouton disparaît avec le tag : un focus perdu passe à « + Tag »,
            // sans le reprendre à un champ où l'on est allé entre-temps.
            onSuccess: () => void nextTick(restoreFocus),
        },
    );
}

function restoreFocus(): void {
    if (
        document.activeElement === null ||
        document.activeElement === document.body
    ) {
        addButton.value?.focus();
    }
}
</script>

<template>
    <div class="flex min-w-0 flex-wrap items-center gap-1.5" data-test="element-tags">
        <TagIcon
            class="size-3.5 shrink-0 text-muted-foreground"
            :stroke-width="1.75"
            aria-hidden="true"
        />
        <ul v-if="tags.length > 0" class="contents" aria-label="Tags">
            <li
                v-for="tag in tags"
                :key="tag.id"
                class="inline-flex max-w-full min-w-0 items-center gap-1 rounded-sm border border-dashed px-1.5 text-xs leading-5 text-foreground"
                data-test="element-tag"
            >
                <span class="min-w-0 [overflow-wrap:anywhere]">{{ tag.name }}</span>
                <button
                    v-if="canApply"
                    type="button"
                    class="relative shrink-0 cursor-pointer rounded-sm text-muted-foreground outline-none after:absolute after:-inset-2.5 hover:text-destructive focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    :aria-label="`Retirer le tag ${tag.name}`"
                    :title="`Retirer le tag ${tag.name}`"
                    data-test="remove-tag"
                    @click="remove(tag)"
                >
                    <X class="size-3" aria-hidden="true" />
                </button>
            </li>
        </ul>
        <span v-else-if="!canApply" class="text-muted-foreground" data-test="no-tag">
            <span aria-hidden="true">—</span>
            <span class="sr-only">{{ TAG_COPY.empty }}</span>
        </span>

        <DropdownMenu v-if="canApply" v-model:open="open">
            <DropdownMenuTrigger as-child>
                <button
                    ref="addButton"
                    type="button"
                    class="inline-flex min-h-8 cursor-pointer items-center gap-1 rounded-sm px-1.5 text-xs font-medium text-primary outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    aria-label="Ajouter un tag"
                    data-test="add-tag"
                >
                    <Plus class="size-3" aria-hidden="true" />
                    Tag
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" class="max-h-72 w-60">
                <p
                    v-if="options === undefined"
                    class="px-2 py-1.5 text-sm text-muted-foreground"
                    aria-busy="true"
                >
                    Chargement…
                </p>
                <p
                    v-else-if="emptyText"
                    class="px-2 py-1.5 text-sm text-muted-foreground"
                    data-test="tag-menu-empty"
                >
                    {{ emptyText }}
                </p>
                <template v-else>
                    <DropdownMenuItem
                        v-for="tag in available"
                        :key="tag.id"
                        class="[overflow-wrap:anywhere]"
                        data-test="tag-option"
                        @select="add(tag)"
                    >
                        {{ tag.name }}
                    </DropdownMenuItem>
                </template>
                <template v-if="!canManage">
                    <DropdownMenuSeparator />
                    <p class="px-2 py-1.5 text-xs text-muted-foreground" data-test="tag-menu-hint">
                        {{ TAG_COPY.agentHint }}
                    </p>
                </template>
            </DropdownMenuContent>
        </DropdownMenu>
    </div>
</template>
