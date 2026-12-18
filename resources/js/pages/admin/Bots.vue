<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import BotCard from '@/components/admin/BotCard.vue';
import BotFormDialog from '@/components/admin/BotFormDialog.vue';
import ReplaceTokenDialog from '@/components/admin/ReplaceTokenDialog.vue';
import { Button } from '@/components/ui/button';
import type { AdminBot, TeamOption } from '@/types';

defineProps<{
    bots: AdminBot[];
    teams: TeamOption[];
}>();

const addOpen = ref(false);
const replaceOpen = ref(false);
const botToReplace = ref<AdminBot | null>(null);

function openReplace(bot: AdminBot): void {
    botToReplace.value = bot;
    replaceOpen.value = true;
}
</script>

<template>
    <Head title="Bots Telegram" />

    <div class="flex-1 px-6 pt-5 pb-8">
        <header class="mb-4 flex items-center gap-3">
            <h1 class="text-[22px] leading-tight font-semibold tracking-[-0.01em]">
                Bots Telegram
            </h1>
            <div class="ml-auto">
                <Button data-test="new-bot" @click="addOpen = true">
                    <Plus />
                    Ajouter un bot
                </Button>
            </div>
        </header>

        <p
            v-if="bots.length === 0"
            class="rounded-lg border bg-card px-4 py-6 text-center text-muted-foreground"
        >
            Aucun bot enregistré.
        </p>

        <div class="flex flex-col gap-3">
            <BotCard
                v-for="bot in bots"
                :key="bot.id"
                :bot="bot"
                :teams="teams"
                @replace-token="openReplace"
            />
        </div>

        <BotFormDialog v-model:open="addOpen" :teams="teams" />
        <ReplaceTokenDialog v-model:open="replaceOpen" :bot="botToReplace" />
    </div>
</template>
