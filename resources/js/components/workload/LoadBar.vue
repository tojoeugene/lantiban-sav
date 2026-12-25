<script setup lang="ts">
import { computed } from 'vue';
import { loadLabel, loadSegments } from '@/lib/workload';
import type { LoadCounts } from '@/lib/workload';

// Barre de charge (DESIGN.md) : tickets nouveaux, ouverts et en attente, à
// l'échelle du membre le plus chargé. Le texte dit les trois nombres : la
// couleur n'est jamais seule.
const props = defineProps<{
    counts: LoadCounts;
    highest: number;
}>();

const segments = computed(() => loadSegments(props.counts, props.highest));
const label = computed(() => loadLabel(props.counts));
</script>

<template>
    <div
        class="flex h-2.5 min-w-32 overflow-hidden rounded-full bg-muted"
        role="img"
        :aria-label="label"
        :title="label"
        data-test="load-bar"
    >
        <span
            v-for="segment in segments"
            :key="segment.key"
            class="block h-full"
            :class="segment.class"
            :style="{ width: `${segment.width}%` }"
            :data-test="`load-${segment.key}`"
        />
    </div>
</template>
