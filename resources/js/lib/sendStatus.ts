import { SendStatus, SendStatusLabels } from '@/types/enums.generated';

export type SendStatusView = {
    label: string;
    icon: 'clock' | 'check' | 'alert';
    tone: 'muted' | 'success' | 'destructive';
};

/**
 * Libellé, icône et ton du statut d'envoi d'une réponse (E03-REQ-28). Les
 * libellés viennent de l'enum PHP exportée : rien n'est recopié ici (AD-11).
 */
export function sendStatusView(status: SendStatus): SendStatusView {
    switch (status) {
        case SendStatus.Pending:
            return {
                label: SendStatusLabels[status],
                icon: 'clock',
                tone: 'muted',
            };
        case SendStatus.Sent:
            return {
                label: SendStatusLabels[status],
                icon: 'check',
                tone: 'success',
            };
        case SendStatus.Failed:
            return {
                label: SendStatusLabels[status],
                icon: 'alert',
                tone: 'destructive',
            };
    }
}

/** Nombre de réponses en échec parmi les messages affichés. */
export function failedReplyCount(
    messages: { sendStatus: SendStatus | null }[],
): number {
    return messages.filter((message) => message.sendStatus === SendStatus.Failed)
        .length;
}

/** La bannière du fil apparaît à partir de deux réponses en échec (Q45 §6). */
export function showFailureBanner(
    messages: { sendStatus: SendStatus | null }[],
): boolean {
    return failedReplyCount(messages) >= 2;
}

/** Texte de la bannière : « {n} réponses n'ont pas été envoyées. … ». */
export function failureBannerText(count: number): string {
    return `${count} réponses n'ont pas été envoyées. Réessayez sous chaque réponse en échec.`;
}
