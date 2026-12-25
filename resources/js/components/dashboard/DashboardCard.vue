<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref, useId } from 'vue';
import { DASHBOARD_COPY } from '@/lib/dashboard';

// Carte d'une liste de travail : titre, total, « Tout voir », puis les lignes
// ou le texte de la liste vide.
defineProps<{
    title: string;
    total: number;
    url: string;
    empty: string;
}>();

const titleId = useId();
const heading = ref<HTMLElement | null>(null);

// Reçoit le focus quand la ligne qui l'avait disparaît (« M'affecter »).
defineExpose({
    focusTitle: () => heading.value?.focus(),
    contains: (element: Element) =>
        heading.value?.closest('section')?.contains(element) ?? false,
});
</script>

<template>
    <section
        class="overflow-hidden rounded-lg border bg-card text-card-foreground"
        :aria-labelledby="titleId"
    >
        <header class="flex items-center gap-2 border-b px-4 py-2">
            <h2
                :id="titleId"
                ref="heading"
                tabindex="-1"
                class="rounded-sm text-[15px] font-semibold focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            >
                {{ title }}
            </h2>
            <span
                class="text-[12.5px] text-muted-foreground tabular-nums"
                data-test="list-total"
            >
                {{ total }}
            </span>
            <Link
                :href="url"
                class="ml-auto inline-flex min-h-8 items-center rounded-sm text-[13px] text-primary underline-offset-4 hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                :aria-label="`${DASHBOARD_COPY.seeAll} : ${title}`"
                data-test="see-all"
            >
                {{ DASHBOARD_COPY.seeAll }}
            </Link>
        </header>

        <div
            v-if="total === 0"
            class="px-4 py-6 text-center text-muted-foreground"
            data-test="empty-card"
        >
            <p>{{ empty }}</p>
        </div>
        <ul v-else class="divide-y">
            <slot />
        </ul>
    </section>
</template>
