<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import type { ConversationPagination } from '@/types';

// Pas de défilement infini : « Page X sur Y » et deux liens (EXPERIENCE.md).
withDefaults(
    defineProps<{
        pagination: ConversationPagination;
        label?: string;
    }>(),
    { label: 'Pagination des conversations' },
);
</script>

<template>
    <nav
        v-if="pagination.lastPage > 1"
        class="flex items-center justify-between gap-2 border-t px-3 py-2 text-xs text-muted-foreground"
        :aria-label="label"
    >
        <Button
            v-if="pagination.prevUrl"
            as-child
            variant="outline"
            size="sm"
        >
            <Link
                :href="pagination.prevUrl"
                preserve-state
                preserve-scroll
                data-test="page-prev"
            >
                Précédente
            </Link>
        </Button>
        <span v-else />

        <span data-test="page-status">
            Page {{ pagination.currentPage }} sur {{ pagination.lastPage }}
        </span>

        <Button
            v-if="pagination.nextUrl"
            as-child
            variant="outline"
            size="sm"
        >
            <Link
                :href="pagination.nextUrl"
                preserve-state
                preserve-scroll
                data-test="page-next"
            >
                Suivante
            </Link>
        </Button>
        <span v-else />
    </nav>
</template>
