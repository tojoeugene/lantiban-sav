<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import {
    Bot,
    CircleCheck,
    CircleX,
    KeyRound,
    Lock,
    RefreshCw,
    TriangleAlert,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { formatFull, formatRelative } from '@/lib/dates';
import { update } from '@/routes/admin/bots';
import { store as verify } from '@/routes/admin/bots/verification';
import type { AdminBot, TeamOption } from '@/types';
import { BotStatus, BotStatusLabels } from '@/types/enums.generated';

const props = defineProps<{
    bot: AdminBot;
    teams: TeamOption[];
}>();

const emit = defineEmits<{ replaceToken: [bot: AdminBot] }>();

const page = usePage();
const timeZone = computed(() => page.props.app.displayTimezone);

const form = useForm({
    name: props.bot.name,
    default_team_id: props.bot.defaultTeamId,
});

watch(
    () => [props.bot.name, props.bot.defaultTeamId] as const,
    ([name, teamId]) => {
        form.defaults({ name, default_team_id: teamId }).reset();
    },
);

function save(): void {
    form.put(update(props.bot.id).url, { preserveScroll: true });
}

const checking = ref(false);

function check(): void {
    router.post(
        verify(props.bot.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => {
                checking.value = true;
            },
            onFinish: () => {
                checking.value = false;
            },
        },
    );
}

// Le statut est dit par un mot et une icône, jamais par la couleur seule.
const tone = computed(() => {
    switch (props.bot.status) {
        case BotStatus.Connected:
            return { icon: CircleCheck, classes: 'bg-success-soft text-success' };
        case BotStatus.WebhookNotConfigured:
            return { icon: TriangleAlert, classes: 'bg-warning-soft text-warning' };
        default:
            return { icon: CircleX, classes: 'bg-destructive-soft text-destructive' };
    }
});
</script>

<template>
    <article
        class="rounded-lg border bg-card"
        :data-test="`bot-card-${bot.id}`"
    >
        <header class="flex flex-wrap items-center gap-2 border-b px-4 py-3">
            <Bot class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
            <h2 class="text-base leading-tight font-semibold">{{ bot.name }}</h2>
            <span v-if="bot.username" class="text-muted-foreground">
                @{{ bot.username }}
            </span>
            <span
                class="ml-auto inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[12.5px] font-medium"
                :class="tone.classes"
                data-test="bot-status"
            >
                <component :is="tone.icon" class="size-3.5" aria-hidden="true" />
                {{ BotStatusLabels[bot.status] }}
                <span
                    v-if="bot.status === BotStatus.WebhookError && bot.webhookLastErrorAt"
                    class="font-normal"
                    :title="formatFull(bot.webhookLastErrorAt, timeZone)"
                >
                    (dernier essai {{ formatRelative(bot.webhookLastErrorAt, timeZone) }})
                </span>
            </span>
        </header>

        <div class="grid gap-4 px-4 py-3">
            <form class="grid items-start gap-3 md:grid-cols-3" novalidate @submit.prevent="save">
                <div class="flex flex-col gap-[5px]">
                    <Label :for="`bot-name-${bot.id}`" class="text-[13px] font-semibold">
                        Nom d'affichage
                    </Label>
                    <Input
                        :id="`bot-name-${bot.id}`"
                        v-model="form.name"
                        autocomplete="off"
                        required
                        :aria-invalid="form.errors.name ? true : undefined"
                    />
                    <InputError :message="form.errors.name" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <Label :for="`bot-team-${bot.id}`" class="text-[13px] font-semibold">
                        Équipe par défaut (R26)
                    </Label>
                    <Select
                        :model-value="String(form.default_team_id)"
                        @update:model-value="form.default_team_id = Number($event)"
                    >
                        <SelectTrigger
                            :id="`bot-team-${bot.id}`"
                            class="w-full"
                            :aria-invalid="form.errors.default_team_id ? true : undefined"
                        >
                            <SelectValue placeholder="Choisir une équipe" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="team in teams"
                                :key="team.id"
                                :value="String(team.id)"
                            >
                                {{ team.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <span class="text-[12.5px] text-muted-foreground">
                        Reçoit les nouvelles conversations, sans agent.
                    </span>
                    <InputError :message="form.errors.default_team_id" />
                </div>

                <div class="flex flex-col gap-[5px]">
                    <span class="text-[13px] font-semibold">Token</span>
                    <p
                        v-if="bot.tokenRegisteredAt"
                        class="flex items-start gap-1.5 py-[7px] text-muted-foreground"
                        data-test="token-registered"
                    >
                        <Lock class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <span>
                            Token enregistré le
                            {{ formatFull(bot.tokenRegisteredAt, timeZone) }}. Il
                            n'est jamais réaffiché.
                        </span>
                    </p>
                </div>

                <div class="md:col-span-3">
                    <Button type="submit" :disabled="form.processing || !form.isDirty">
                        <Spinner v-if="form.processing" />
                        Enregistrer
                    </Button>
                </div>
            </form>

            <div class="flex flex-wrap items-center gap-2 border-t pt-3">
                <Button
                    variant="outline"
                    type="button"
                    @click="emit('replaceToken', bot)"
                >
                    <KeyRound />
                    Remplacer le token
                </Button>
                <Button
                    variant="outline"
                    type="button"
                    :disabled="checking"
                    data-test="check-bot"
                    @click="check"
                >
                    <Spinner v-if="checking" />
                    <RefreshCw v-else />
                    Vérifier la connexion
                </Button>
                <span
                    v-if="bot.statusCheckedAt"
                    class="text-[12.5px] text-muted-foreground"
                    :title="formatFull(bot.statusCheckedAt, timeZone)"
                >
                    Dernière vérification :
                    {{ formatRelative(bot.statusCheckedAt, timeZone) }}
                </span>
            </div>
        </div>
    </article>
</template>
