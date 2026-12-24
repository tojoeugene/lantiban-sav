import type { NamedRef, ThreadMessage, TicketDetail, TicketTeamOption } from '@/types';
import {
    MessageDirection,
    TicketStatus,
    TicketStatusLabels,
} from '@/types/enums.generated';

/** Valeur du menu « Agent » quand personne n'est choisi (Q55 §2). */
export const NO_AGENT = 'none';

export const NO_AGENT_LABEL = 'Personne en particulier';

export type AgentChoice = { value: string; label: string };

/**
 * Équipe présélectionnée dans « Nouveau ticket » (Q55 §2) : la première
 * équipe de l'utilisateur (les options arrivent triées par nom), aucune s'il
 * n'en a pas.
 */
export function defaultTeamId(options: readonly TicketTeamOption[]): number | null {
    return options.find((option) => option.mine)?.id ?? null;
}

/** Membres actifs de l'équipe choisie, dans l'ordre reçu (par nom). */
export function agentsForTeam(
    options: readonly TicketTeamOption[],
    teamId: number | null,
): NamedRef[] {
    return options.find((option) => option.id === teamId)?.members ?? [];
}

/**
 * Menu « Agent » (Q55 §2) : « Personne en particulier » d'abord, puis les
 * membres de l'équipe choisie. Changer d'équipe remet « Personne en
 * particulier » (`agentAfterTeamChange`).
 */
export function agentChoices(
    options: readonly TicketTeamOption[],
    teamId: number | null,
): AgentChoice[] {
    return [
        { value: NO_AGENT, label: NO_AGENT_LABEL },
        ...agentsForTeam(options, teamId).map((member) => ({
            value: String(member.id),
            label: member.name,
        })),
    ];
}

export function agentAfterTeamChange(): null {
    return null;
}

/**
 * Équipe présélectionnée quand le ticket part d'une conversation (Q56 §4) :
 * celle de la conversation si elle est proposée, sinon celle de Q55 §2.
 */
export function defaultTeamForConversation(
    options: readonly TicketTeamOption[],
    conversationTeamId: number | null,
): number | null {
    if (
        conversationTeamId !== null &&
        options.some((option) => option.id === conversationTeamId)
    ) {
        return conversationTeamId;
    }

    return defaultTeamId(options);
}

/**
 * Client proposé pour un ticket créé depuis des messages (Q56 §4) : la fiche
 * commune quand chaque message entrant choisi a un auteur lié à exactement
 * une fiche, la même pour tous. Une réponse ne compte pas ; sans message
 * entrant, aucun client.
 */
export function proposedCustomer(
    messages: readonly Pick<ThreadMessage, 'direction' | 'senderCustomers'>[],
): NamedRef | null {
    const incoming = messages.filter(
        (message) => message.direction === MessageDirection.Incoming,
    );

    if (incoming.length === 0) {
        return null;
    }

    let common: NamedRef | null = null;

    for (const message of incoming) {
        const [only, ...others] = message.senderCustomers;

        if (only === undefined || others.length > 0) {
            return null;
        }

        if (common !== null && common.id !== only.id) {
            return null;
        }

        common = only;
    }

    return common;
}

export type StatusOption = { value: TicketStatus; label: string };

/**
 * Menu « Statut » du détail (Q57 §2) : les cinq statuts dans l'ordre de
 * l'énumération, avec les libellés exportés par le serveur (AD-11).
 */
export function ticketStatusOptions(): StatusOption[] {
    return Object.values(TicketStatus).map((value) => ({
        value,
        label: TicketStatusLabels[value],
    }));
}

/**
 * Valeurs de départ du dialogue « Modifier le ticket » (Q57 §1) : l'échéance
 * vide quand le ticket n'en a pas, le client par son identifiant (son nom est
 * affiché à part, « Aucun » sans client).
 */
export function editTicketDefaults(ticket: TicketDetail): {
    title: string;
    description: string;
    priority: TicketDetail['priority'];
    due_at: string;
    customer_id: number | null;
} {
    return {
        title: ticket.title,
        description: ticket.description ?? '',
        priority: ticket.priority,
        due_at: ticket.dueAt ?? '',
        customer_id: ticket.customer?.id ?? null,
    };
}

export const NO_CUSTOMER_LABEL = 'Aucun';

/** Textes de la section « Commentaires internes » (Q52 §4, Q58). */
export const TICKET_COMMENT_COPY = {
    title: 'Commentaires internes',
    subtitle: 'Jamais envoyés au client.',
    label: 'Ajouter un commentaire',
    placeholder:
        "Commentaire visible uniquement par l'équipe. Il ne sera jamais envoyé sur Telegram.",
    help: 'Ctrl + Entrée pour ajouter',
    submit: 'Ajouter le commentaire',
    empty: 'Aucun commentaire.',
} as const;

/** Texte de Q60, affiché quand la conversation n'est pas lisible. */
export const LINKED_ONLY_HINT =
    'Vous voyez uniquement les messages liés à ce ticket, pas le reste de la conversation.';

/** Le ticket a une conversation que l'utilisateur ne voit pas (Q60). */
export function showsLinkedOnlyHint(
    ticket: Pick<TicketDetail, 'hasConversation' | 'conversationId'>,
): boolean {
    return ticket.hasConversation && ticket.conversationId === null;
}
