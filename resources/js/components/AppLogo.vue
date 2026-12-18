<script setup lang="ts">
// Mégaphone et logotype de la maquette (`.brand`).
const { size = 'md' } = defineProps<{
    size?: 'md' | 'lg';
}>();
</script>

<template>
    <span class="flex items-center gap-2">
        <img
            src="/megaphone.png"
            alt=""
            class="shrink-0 object-contain"
            :class="size === 'lg' ? 'size-10' : 'size-7'"
        />
        <span
            class="leading-none font-bold tracking-[-0.02em]"
            :class="size === 'lg' ? 'text-[26px]' : 'text-[19px]'"
            data-slot="wordmark"
        >
            lanti<span class="text-primary">ban</span>
            <small
                class="mt-[3px] block text-[11px] font-normal tracking-normal text-muted-foreground"
            >
                Helpdesk SAV
            </small>
        </span>
    </span>
</template>
