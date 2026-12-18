<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CircleCheck, Flag, RotateCcw } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import PriorityIndicator from '@/components/conversations/PriorityIndicator.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { update as updatePriority } from '@/routes/conversations/priority';
import { update as updateStatus } from '@/routes/conversations/status';
import type { ConversationDetail } from '@/types';
import { ConversationPriority, ConversationStatus } from '@/types/enums.generated';

// Fermer, rouvrir et changer la priorité (F06, R25), pour qui peut modifier la
// conversation. La valeur demandée est explicite : deux agents qui ferment en
// même temps obtiennent le même résultat (Q46 §3). `preserveState` garde les
// brouillons du composeur pendant le rechargement.
const props = defineProps<{
    conversation: Pick<ConversationDetail, 'id' | 'status' | 'priority'>;
}>();

const busy = ref(false);

function put(
    url: string,
    data: { status: ConversationStatus } | { priority: ConversationPriority },
): void {
    router.put(url, data, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            busy.value = true;
        },
        onFinish: () => {
            busy.value = false;
        },
        onError: (errors) => {
            const message = errors.priority ?? errors.status;

            if (message) {
                toast.error(message);
            }
        },
    });
}

function changePriority(value: unknown): void {
    const priority = value as ConversationPriority;

    if (priority === props.conversation.priority) {
        return;
    }

    put(updatePriority(props.conversation.id).url, { priority });
}

function toggleStatus(): void {
    put(updateStatus(props.conversation.id).url, {
        status:
            props.conversation.status === ConversationStatus.Open
                ? ConversationStatus.Closed
                : ConversationStatus.Open,
    });
}
</script>

<template>
    <div class="ml-auto flex items-center gap-2" data-test="conversation-actions">
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="busy"
                    data-test="priority-menu"
                >
                    <Flag :stroke-width="1.75" />
                    Priorité
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuRadioGroup
                    :model-value="conversation.priority"
                    @update:model-value="changePriority"
                >
                    <DropdownMenuRadioItem
                        v-for="priority in Object.values(ConversationPriority)"
                        :key="priority"
                        :value="priority"
                        :data-test="`priority-${priority}`"
                    >
                        <PriorityIndicator :priority="priority" />
                    </DropdownMenuRadioItem>
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>

        <Button
            type="button"
            variant="outline"
            size="sm"
            :disabled="busy"
            data-test="toggle-status"
            @click="toggleStatus"
        >
            <template v-if="conversation.status === ConversationStatus.Open">
                <CircleCheck :stroke-width="1.75" />
                Fermer
            </template>
            <template v-else>
                <RotateCcw :stroke-width="1.75" />
                Rouvrir
            </template>
        </Button>
    </div>
</template>
