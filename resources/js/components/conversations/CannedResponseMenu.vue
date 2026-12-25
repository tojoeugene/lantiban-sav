<script setup lang="ts">
import { TextAlignStart } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { reloadProps } from '@/composables/useRealtime';
import { CANNED_COPY, filterCannedResponses } from '@/lib/cannedResponses';
import type { CannedResponse } from '@/types';

// Menu « Réponses prédéfinies » du composeur (F16, Q67) : la liste est demandée
// au serveur à chaque ouverture. Choisir ne fait que rendre le texte au parent,
// qui le place dans le brouillon : rien n'est envoyé.
const props = defineProps<{ responses?: CannedResponse[] }>();

const emit = defineEmits<{ choose: [content: string] }>();

const open = ref(false);
const query = ref('');
// Après un choix, le focus va au champ de réponse et non au bouton.
let chosen = false;

const results = computed(() =>
    filterCannedResponses(props.responses ?? [], query.value),
);

function load(): void {
    reloadProps(['cannedResponses']);
}

watch(open, (isOpen) => {
    if (isOpen) {
        query.value = '';
        chosen = false;
        load();
    }
});

// Une visite complète de la même page retire la liste chargée à la demande.
watch(
    () => props.responses,
    (next) => {
        if (open.value && next === undefined) {
            load();
        }
    },
);

function choose(response: CannedResponse): void {
    chosen = true;
    open.value = false;
    emit('choose', response.content);
}

function onCloseAutoFocus(event: Event): void {
    if (chosen) {
        event.preventDefault();
        chosen = false;
    }
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                type="button"
                variant="outline"
                size="sm"
                data-test="canned-responses"
            >
                <TextAlignStart :stroke-width="1.75" />
                {{ CANNED_COPY.button }}
            </Button>
        </PopoverTrigger>

        <PopoverContent
            side="top"
            align="start"
            class="flex max-h-[min(20rem,var(--reka-popover-content-available-height))] w-80 flex-col gap-1.5 p-1.5"
            :aria-label="CANNED_COPY.button"
            @close-auto-focus="onCloseAutoFocus"
        >
            <Input
                v-model="query"
                type="search"
                autocomplete="off"
                :aria-label="CANNED_COPY.filter"
                :placeholder="CANNED_COPY.filter"
                data-test="canned-filter"
            />
            <p
                v-if="responses === undefined"
                class="px-2 py-1.5 text-sm text-muted-foreground"
                aria-busy="true"
                data-test="canned-loading"
            >
                {{ CANNED_COPY.loading }}
            </p>
            <p
                v-else-if="results.length === 0"
                class="px-2 py-1.5 text-sm text-muted-foreground"
                role="status"
                data-test="canned-empty"
            >
                {{ CANNED_COPY.empty }}
            </p>
            <ul v-else class="min-h-0 flex-1 overflow-y-auto">
                <li v-for="response in results" :key="response.id">
                    <button
                        type="button"
                        class="flex w-full cursor-pointer flex-col rounded-md px-2 py-1.5 text-left text-sm outline-none hover:bg-accent focus-visible:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset"
                        data-test="canned-option"
                        @click="choose(response)"
                    >
                        <span class="font-semibold [overflow-wrap:anywhere]">
                            {{ response.title }}
                        </span>
                        <span
                            class="line-clamp-2 text-xs [overflow-wrap:anywhere] text-muted-foreground"
                        >
                            {{ response.content }}
                        </span>
                    </button>
                </li>
            </ul>
        </PopoverContent>
    </Popover>
</template>
