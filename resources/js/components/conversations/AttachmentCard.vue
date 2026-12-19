<script setup lang="ts">
import { CircleAlert, Download, Paperclip } from '@lucide/vue';
import { computed } from 'vue';
import { formatFileSize } from '@/lib/attachments';
import { cn } from '@/lib/utils';
import { download, preview } from '@/routes/attachments';
import type { MessageAttachment } from '@/types';
import { AttachmentStatus } from '@/types/enums.generated';

// Fichier reçu d'un message (Q47 §7) : une image de l'aperçu s'affiche en
// aperçu ; tout autre fichier stocké en carte avec « Télécharger ». Un fichier
// en attente, trop volumineux ou en échec n'a que son nom et son texte. Les
// adresses viennent de Wayfinder ; aucun chemin ne passe par les props.
const props = defineProps<{
    attachment: MessageAttachment;
    typeLabel: string;
}>();

const name = computed(() => props.attachment.name ?? 'Fichier');
const size = computed(() => formatFileSize(props.attachment.size));
const downloadUrl = computed(() => download(props.attachment.id).url);
const previewUrl = computed(() => preview(props.attachment.id).url);
const stored = computed(
    () => props.attachment.status === AttachmentStatus.Stored,
);
const tooLarge = computed(
    () => props.attachment.status === AttachmentStatus.TooLarge,
);
const unavailable = computed(
    () =>
        props.attachment.status === AttachmentStatus.Failed ||
        props.attachment.status === AttachmentStatus.Unsupported,
);
const caption = computed(() =>
    [name.value, props.typeLabel, size.value].filter(Boolean).join(' · '),
);
</script>

<template>
    <div
        v-if="stored && attachment.previewable"
        class="flex flex-col gap-1 text-sm"
        data-test="attachment-card"
        :data-attachment-status="attachment.status"
    >
        <a
            :href="previewUrl"
            target="_blank"
            rel="noopener"
            data-test="attachment-preview"
        >
            <img
                :src="previewUrl"
                :alt="attachment.name ?? typeLabel"
                loading="lazy"
                class="h-60 w-60 max-w-full rounded-md border bg-muted/40 object-contain"
            />
        </a>
        <span class="text-xs text-muted-foreground">{{ caption }}</span>
        <a
            :href="downloadUrl"
            download
            :aria-label="`Télécharger ${name}`"
            class="inline-flex items-center gap-1 text-xs font-semibold text-primary underline underline-offset-2"
            data-test="attachment-download"
        >
            <Download class="size-3.5" :stroke-width="1.75" aria-hidden="true" />
            Télécharger
        </a>
    </div>

    <div
        v-else
        :class="
            cn(
                'flex items-center gap-2 rounded-lg border bg-card px-3 py-2 text-sm text-card-foreground',
                tooLarge && 'border-dashed text-muted-foreground',
            )
        "
        data-test="attachment-card"
        :data-attachment-status="attachment.status"
    >
        <CircleAlert
            v-if="unavailable"
            class="size-4 shrink-0 text-muted-foreground"
            :stroke-width="1.75"
            aria-hidden="true"
        />
        <Paperclip
            v-else
            class="size-4 shrink-0 text-muted-foreground"
            :stroke-width="1.75"
            aria-hidden="true"
        />
        <span class="min-w-0 flex-1">
            <span class="block truncate font-medium">{{ name }}</span>
            <span
                v-if="stored"
                class="block text-xs text-muted-foreground"
            >
                {{ [typeLabel, size].filter(Boolean).join(' · ') }}
            </span>
            <template v-else>
                <span
                    v-if="tooLarge && size"
                    class="block text-xs text-muted-foreground"
                >
                    {{ size }}
                </span>
                <span
                    class="block text-xs text-muted-foreground"
                    data-test="attachment-notice"
                >
                    {{ attachment.notice }}
                </span>
            </template>
        </span>
        <a
            v-if="stored"
            :href="downloadUrl"
            download
            :aria-label="`Télécharger ${name}`"
            class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-primary underline underline-offset-2"
            data-test="attachment-download"
        >
            <Download class="size-3.5" :stroke-width="1.75" aria-hidden="true" />
            Télécharger
        </a>
    </div>
</template>
