<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { ListTodo } from '@lucide/vue';
import { computed } from 'vue';
import { formatFull } from '@/lib/dates';

const props = defineProps<{
    now: string;
}>();

const page = usePage();
const currentDateTime = computed(() =>
    formatFull(props.now, page.props.app.displayTimezone),
);
</script>

<template>
    <Head title="Tableau de bord" />

    <div class="flex-1 px-6 pt-5 pb-8">
        <header class="mb-4">
            <h1 class="text-[22px] leading-tight font-semibold tracking-[-0.01em]">
                Tableau de bord
            </h1>
            <p class="mt-1 text-muted-foreground">
                <time :datetime="now" data-test="current-date-time">
                    {{ currentDateTime }}
                </time>
            </p>
        </header>

        <section
            class="rounded-lg border bg-card text-card-foreground"
            aria-labelledby="my-tasks"
        >
            <h2
                id="my-tasks"
                class="border-b px-4 py-3 text-[15px] font-semibold"
            >
                Mes tâches
            </h2>
            <div
                class="flex flex-col items-center gap-2 px-4 py-10 text-center text-muted-foreground"
            >
                <ListTodo class="size-6" :stroke-width="1.75" />
                <p>Aucune tâche en cours.</p>
            </div>
        </section>
    </div>
</template>
