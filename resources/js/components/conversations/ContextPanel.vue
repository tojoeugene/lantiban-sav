<script setup lang="ts">
import type { ConversationDetail } from '@/types';

// Panneau de contexte : l'interlocuteur d'une conversation privée, le bot, le
// sujet et les membres présents d'un groupe (Q44 §4). Clients et tickets
// arrivent avec leurs propres stories.
defineProps<{
    conversation: ConversationDetail;
}>();
</script>

<template>
    <aside
        class="w-context shrink-0 overflow-y-auto border-l bg-card px-4 py-4 text-sm"
        aria-label="Contexte"
        data-test="context-panel"
    >
        <template v-if="conversation.participant">
            <h3
                class="mb-2 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
            >
                Participant Telegram
            </h3>
            <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                <dt class="text-muted-foreground">Nom</dt>
                <dd data-test="participant-name">
                    {{ conversation.participant.name }}
                </dd>
                <dt class="text-muted-foreground">Utilisateur</dt>
                <dd data-test="participant-username">
                    <template v-if="conversation.participant.username">
                        @{{ conversation.participant.username }}
                    </template>
                    <template v-else>—</template>
                </dd>
                <dt class="text-muted-foreground">ID</dt>
                <dd class="font-mono text-xs" data-test="participant-id">
                    {{ conversation.participant.telegramId }}
                </dd>
            </dl>
        </template>

        <template v-else>
            <h3
                class="mb-2 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
            >
                Groupe
            </h3>
            <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                <dt class="text-muted-foreground">Bot</dt>
                <dd data-test="bot">
                    {{ conversation.bot.name }}
                    <template v-if="conversation.bot.username">
                        · @{{ conversation.bot.username }}
                    </template>
                </dd>
                <template v-if="conversation.topic">
                    <dt class="text-muted-foreground">Sujet</dt>
                    <dd data-test="topic">{{ conversation.topic }}</dd>
                </template>
            </dl>

            <h3
                class="mt-5 mb-2 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
            >
                Membres
            </h3>
            <ul
                v-if="conversation.members && conversation.members.length > 0"
                class="flex flex-col gap-1"
                data-test="members"
            >
                <li v-for="member in conversation.members" :key="member.id">
                    {{ member.name }}
                    <span
                        v-if="member.username && !member.name.startsWith('@')"
                        class="text-muted-foreground"
                    >
                        @{{ member.username }}
                    </span>
                </li>
            </ul>
            <p v-else class="text-muted-foreground">Aucun membre connu.</p>
        </template>
    </aside>
</template>
