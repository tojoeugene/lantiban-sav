<script setup lang="ts">
import { getInitials } from '@/composables/useInitials';
import type { User } from '@/types';

const { showEmail = true } = defineProps<{
    user: User;
    showEmail?: boolean;
}>();
</script>

<template>
    <span
        class="grid size-7 shrink-0 place-items-center rounded-full bg-primary-soft text-[11px] font-bold text-primary"
        aria-hidden="true"
    >
        {{ getInitials(user.name) }}
    </span>
    <span class="hidden min-w-0 flex-1 leading-tight xl:grid">
        <b class="truncate font-semibold">{{ user.name }}</b>
        <small
            v-if="showEmail"
            class="truncate text-[12.5px] text-muted-foreground"
        >
            {{ user.email }}
        </small>
    </span>
</template>
