import type { ConversationFilters } from '@/types';
import { ConversationPriority } from '@/types/enums.generated';
import type {
    ConversationKind,
    ConversationStatus,
} from '@/types/enums.generated';

// Filtres de la liste des conversations (F06, Q44, Q68) : URL, menus et
// textes, sans accès réseau.

/** Clés d'URL : ConversationFilters::KEY_* côté serveur. */
export type ConversationListQuery = {
    type?: ConversationKind;
    equipe?: number;
    agent_id?: number;
    non_affectees?: string;
    statut?: ConversationStatus;
    priorite?: string;
};

export const CONVERSATION_LIST_COPY = {
    allStatuses: 'Tous les statuts',
    priority: 'Priorité',
} as const;

/**
 * Paramètres d'URL des seuls filtres actifs, miroir de
 * `ConversationFilters::toQuery`.
 */
export function conversationListQuery(
    filters: ConversationFilters,
): ConversationListQuery {
    const query: ConversationListQuery = {};

    if (filters.type !== null) {
        query.type = filters.type;
    }

    if (filters.teamId !== null) {
        query.equipe = filters.teamId;
    }

    if (filters.agentId !== null) {
        query.agent_id = filters.agentId;
    }

    if (filters.unassigned) {
        query.non_affectees = '1';
    }

    if (filters.status !== null) {
        query.statut = filters.status;
    }

    if (filters.priorities.length > 0) {
        query.priorite = filters.priorities.join(',');
    }

    return query;
}

export function hasConversationFilter(filters: ConversationFilters): boolean {
    return Object.keys(conversationListQuery(filters)).length > 0;
}

export function clearedConversationFilters(): ConversationFilters {
    return {
        type: null,
        teamId: null,
        agentId: null,
        unassigned: false,
        status: null,
        priorities: [],
    };
}

/** Coche ou décoche une priorité, dans l'ordre de l'énumération. */
export function togglePriority(
    priorities: readonly ConversationPriority[],
    priority: ConversationPriority,
): ConversationPriority[] {
    const chosen = priorities.includes(priority)
        ? priorities.filter((value) => value !== priority)
        : [...priorities, priority];

    return Object.values(ConversationPriority).filter((value) =>
        chosen.includes(value),
    );
}

/** Bouton du menu : « Priorité », ou « Priorité (2) ». */
export function prioritySummary(
    priorities: readonly ConversationPriority[],
): string {
    return priorities.length === 0
        ? CONVERSATION_LIST_COPY.priority
        : `${CONVERSATION_LIST_COPY.priority} (${priorities.length})`;
}
