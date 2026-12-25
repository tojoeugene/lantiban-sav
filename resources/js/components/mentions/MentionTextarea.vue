<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue';
import { Textarea } from '@/components/ui/textarea';
import { reloadProps } from '@/composables/useRealtime';
import { insertAt } from '@/lib/cannedResponses';
import {
    atSigns,
    filterColleagues,
    insertMention,
    mentionCountAnnouncement,
    mentionQuery,
    shiftMentions,
} from '@/lib/mentions';
import type {
    DraftMention,
    Mentionable,
    MentionQuery,
    MentionRange,
} from '@/lib/mentions';

// Champ d'une note, d'un commentaire (Q64, Q74) ou d'une réponse à un groupe
// (Q65, Q75) avec son menu « @ ». La liste (collègues ou participants) est
// demandée au serveur au premier « @ ». Le champ garde le
// focus : le menu se pilote au clavier par `aria-activedescendant`. Les
// attributs et écouteurs du parent vont au champ (dont Ctrl + Entrée).
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        modelValue: string;
        mentions: DraftMention[];
        mentionables?: Mentionable[];
        // Prop de la page à demander quand la liste manque.
        reload?: 'mentionables' | 'groupMembers';
        title?: string;
        announce?: (count: number) => string;
    }>(),
    {
        mentionables: undefined,
        reload: 'mentionables',
        title: 'Collègues',
        announce: mentionCountAnnouncement,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
    'update:mentions': [value: DraftMention[]];
}>();

const field = ref<InstanceType<typeof Textarea> | null>(null);
const list = ref<HTMLElement | null>(null);
const listId = useId();
const active = ref<MentionQuery | null>(null);
// Le `@` fermé par Échap ou déjà choisi.
const dismissedAt = ref<number | null>(null);
// Les `@` d'un texte inséré sans saisie (`insertText`), suivis comme les mentions.
const quiet = ref<MentionRange[]>([]);
const highlighted = ref(0);
// Saisie par composition (IME, claviers Android) : `v-model` n'émet rien
// jusqu'à `compositionend`, le modèle est donc en retard sur le champ.
let composing = false;
// Collègue choisi pendant une composition, inséré quand le texte est arrivé.
let pending: { colleague: Mentionable; start: number } | null = null;

const results = computed(() =>
    active.value === null || props.mentionables === undefined
        ? []
        : filterColleagues(props.mentionables, active.value.query),
);
const open = computed(() => results.value.length > 0);
const optionId = (index: number): string => `${listId}-option-${index}`;

watch(
    () => active.value?.query,
    () => (highlighted.value = 0),
);
watch(results, (found) => {
    if (highlighted.value >= found.length) {
        highlighted.value = 0;
    }
});
// Liste retirée (redirection après un refus) : le menu se ferme, la saisie
// suivante la redemande.
watch(
    () => props.mentionables,
    (list) => {
        if (list === undefined) {
            active.value = null;
        }
    },
);
// Champ vidé après l'ajout : plus de menu.
watch(
    () => props.modelValue,
    (value) => {
        if (value === '') {
            active.value = null;
            dismissedAt.value = null;
            quiet.value = [];
        }
    },
);

function element(): HTMLTextAreaElement | undefined {
    return field.value?.$el as HTMLTextAreaElement | undefined;
}

// Déplace les positions gardées par le champ à travers une modification.
function shiftKept(before: string, after: string, caret: number): void {
    if (dismissedAt.value !== null) {
        const kept = shiftMentions(
            [{ offset: dismissedAt.value, length: 1 }],
            before,
            after,
            caret,
        );
        dismissedAt.value = kept[0]?.offset ?? null;
    }

    quiet.value = shiftMentions(quiet.value, before, after, caret);
}

function onText(value: string | number): void {
    const before = props.modelValue;
    const after = String(value);
    const caret = element()?.selectionStart ?? after.length;

    shiftKept(before, after, caret);

    const mentions = shiftMentions(props.mentions, before, after, caret);

    emit('update:modelValue', after);
    emit('update:mentions', mentions);

    const next = mentionQuery(after, caret, dismissedAt.value, [
        ...mentions,
        ...quiet.value,
    ]);

    // Redemandée tant qu'elle manque : une demande en échec ne laisse rien.
    // `reloadProps` regroupe les demandes faites pendant un rechargement.
    if (next !== null && props.mentionables === undefined) {
        reloadProps([props.reload]);
    }

    active.value = next;
}

// Le curseur a quitté la requête : le menu se ferme. Seule la saisie l'ouvre.
function onCaretMove(): void {
    const target = element();

    // En composition, le champ précède le modèle et ses mentions.
    if (!composing && active.value !== null && target !== undefined) {
        active.value = mentionQuery(
            target.value,
            target.selectionStart,
            dismissedAt.value,
            [...props.mentions, ...quiet.value],
        );
    }
}

function choose(colleague: Mentionable): void {
    const target = element();
    const query = active.value;

    if (target === undefined || query === null) {
        return;
    }

    if (composing) {
        // Quitter le champ termine la composition : son texte arrive d'abord.
        pending = { colleague, start: query.start };
        target.blur();
        target.focus();

        return;
    }

    insert(colleague, query.start, query.start + 1 + query.query.length);
}

function onCompositionEnd(): void {
    composing = false;

    // `v-model` a reçu l'événement `input` : au tour suivant, le modèle est à jour.
    void nextTick(() => {
        const target = element();

        if (pending === null || target === undefined) {
            return;
        }

        const { colleague, start } = pending;
        pending = null;
        insert(colleague, start, target.selectionStart);
    });
}

function insert(colleague: Mentionable, start: number, caret: number): void {
    const target = element();

    if (target === undefined) {
        return;
    }

    const next = insertMention(
        props.modelValue,
        start,
        caret,
        colleague,
        props.mentions,
    );

    shiftKept(props.modelValue, next.text, next.caret);
    emit('update:modelValue', next.text);
    emit('update:mentions', next.mentions);
    // Sa place réelle : des « @ » ont pu être absorbés devant elle.
    dismissedAt.value = next.mentions.at(-1)?.offset ?? start;
    active.value = null;

    void nextTick(() => {
        target.focus();
        target.setSelectionRange(next.caret, next.caret);
    });
}

// Texte posé sans saisie (réponse prédéfinie, F16, Q77) : au curseur, mentions
// décalées, et jamais de menu « @ » sur un `@` inséré.
function insertText(inserted: string): void {
    const target = element();

    if (target === undefined) {
        return;
    }

    const before = props.modelValue;
    const next = insertAt(before, target.selectionEnd, inserted);
    const mentions = shiftMentions(
        props.mentions,
        before,
        next.text,
        next.caret,
    );

    shiftKept(before, next.text, next.caret);
    quiet.value = [
        ...quiet.value,
        ...atSigns(inserted, next.caret - inserted.length),
    ];
    active.value = null;
    emit('update:modelValue', next.text);
    emit('update:mentions', mentions);

    void nextTick(() => {
        target.focus();
        target.setSelectionRange(next.caret, next.caret);
    });
}

function move(step: 1 | -1): void {
    const count = results.value.length;

    highlighted.value = (highlighted.value + step + count) % count;
    void nextTick(() =>
        list.value
            ?.querySelector(`#${CSS.escape(optionId(highlighted.value))}`)
            ?.scrollIntoView({ block: 'nearest' }),
    );
}

function onKeydown(event: KeyboardEvent): void {
    // Saisie en cours par composition (IME) : les touches sont pour elle.
    if (!open.value || event.isComposing || event.keyCode === 229) {
        return;
    }

    // Ctrl + Entrée reste au parent : il ajoute toujours le texte.
    if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) {
        return;
    }

    if (event.key === 'ArrowDown') {
        move(1);
    } else if (event.key === 'ArrowUp') {
        move(-1);
    } else if (event.key === 'Enter') {
        choose(results.value[highlighted.value]);
    } else if (event.key === 'Escape') {
        // Arrêtée ici : le mode sélection du fil reste ouvert.
        event.stopPropagation();
        dismissedAt.value = active.value?.start ?? null;
        active.value = null;
    } else {
        return;
    }

    event.preventDefault();
}

defineExpose({ focus: () => element()?.focus(), insertText });
</script>

<template>
    <div class="relative">
        <ul
            v-show="open"
            :id="listId"
            ref="list"
            role="listbox"
            :aria-label="title"
            class="absolute bottom-full left-0 z-50 mb-1 max-h-48 w-full max-w-72 overflow-y-auto rounded-lg border bg-popover p-1 text-sm text-popover-foreground shadow-md"
            data-test="mention-menu"
            @mousedown.prevent
        >
            <li
                v-for="(colleague, index) in results"
                :id="optionId(index)"
                :key="colleague.id"
                role="option"
                :aria-selected="index === highlighted"
                class="cursor-pointer rounded-md px-2 py-1"
                :class="index === highlighted && 'bg-accent text-accent-foreground'"
                data-test="mention-option"
                @mousemove="highlighted = index"
                @click="choose(colleague)"
            >
                {{ colleague.name }}
                <span v-if="colleague.detail" class="text-xs text-muted-foreground">
                    · {{ colleague.detail }}
                </span>
            </li>
        </ul>

        <Textarea
            ref="field"
            v-bind="$attrs"
            :model-value="modelValue"
            aria-autocomplete="list"
            :aria-controls="open ? listId : undefined"
            :aria-activedescendant="open ? optionId(highlighted) : undefined"
            @update:model-value="onText"
            @keydown="onKeydown"
            @keyup="onCaretMove"
            @click="onCaretMove"
            @compositionstart="composing = true"
            @compositionend="onCompositionEnd"
            @blur="active = null"
        />

        <p class="sr-only" role="status" aria-live="polite">
            {{ open ? announce(results.length) : '' }}
        </p>
    </div>
</template>
