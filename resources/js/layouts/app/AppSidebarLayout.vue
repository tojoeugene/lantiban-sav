<script setup lang="ts">
import { CloudOff } from '@lucide/vue';
import AppSidebar from '@/components/AppSidebar.vue';
import ShortcutsHelp from '@/components/ShortcutsHelp.vue';
import { Toaster } from '@/components/ui/sonner';
import { useRealtimeShell } from '@/composables/useRealtime';

// Temps réel (Q49) : la coque ouvre la connexion et affiche la bannière de
// repli, non bloquante, quand elle est perdue plus de 3 s.
const { bannerVisible } = useRealtimeShell();
</script>

<template>
    <div class="flex h-svh bg-background text-foreground">
        <AppSidebar />
        <main class="flex min-w-0 flex-1 flex-col overflow-auto">
            <p
                v-if="bannerVisible"
                class="flex items-center gap-2 border-b bg-warning-soft px-4 py-1.5 text-[12.5px] text-warning"
                role="status"
                data-test="realtime-banner"
            >
                <CloudOff
                    class="size-4 shrink-0"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
                Connexion temps réel perdue. Reconnexion…
            </p>
            <slot />
        </main>
        <ShortcutsHelp />
        <Toaster />
    </div>
</template>
