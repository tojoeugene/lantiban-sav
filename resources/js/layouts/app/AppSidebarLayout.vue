<script setup lang="ts">
import AppSidebar from '@/components/AppSidebar.vue';
import { Toaster } from '@/components/ui/sonner';
</script>

<template>
    <div class="flex h-svh bg-background text-foreground">
        <AppSidebar />
        <main class="flex min-w-0 flex-1 flex-col overflow-auto">
            <slot />
        </main>
        <Toaster />
    </div>
</template>
