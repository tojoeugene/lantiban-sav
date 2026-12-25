<script setup lang="ts">
import { computed } from 'vue';
import { splitMentions } from '@/lib/mentions';
import type { MentionRange } from '@/lib/mentions';

// Texte d'une note ou d'un commentaire, les mentions enregistrées en gras
// (Q74 §5). Des chaînes interpolées seulement, sans espace entre les morceaux.
const props = defineProps<{
    text: string;
    mentions: MentionRange[];
}>();

const segments = computed(() => splitMentions(props.text, props.mentions));
</script>

<template>
    <span
        v-for="(segment, index) in segments"
        :key="index"
        :class="{ 'font-semibold': segment.mention }"
        :data-mention="segment.mention ? '' : undefined"
        >{{ segment.text }}</span>
</template>
