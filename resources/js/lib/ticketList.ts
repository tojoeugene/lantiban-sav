import { toggleInOrder } from '@/lib/utils';
import type { TicketListFilters } from '@/types';
import {
    TicketListView,
    TicketPriority,
    TicketStatus,
} from '@/types/enums.generated';

// Liste des tickets (F10, Q59) : URL, filtres et textes, sans accès réseau.

/** Clés d'URL : TicketListFilters::KEY_* côté serveur. */
export type TicketListQuery = {
    vue?: TicketListView;
    statut?: string;
    priorite?: string;
    equipe?: number;
    agent_id?: number;
    en_retard?: string;
};

export const TICKET_LIST_COPY = {
    empty: "Aucun ticket pour l'instant.",
    noMatch: 'Aucun ticket ne correspond à ces filtres.',
    clear: 'Effacer les filtres',
    unassigned: 'Non affecté',
    overdue: 'En retard',
    none: '—',
    allTeams: 'Toutes les équipes',
    allAgents: 'Tous les agents',
    priority: 'Priorité',
} as const;

/**
 * Paramètres d'URL, miroir de `TicketListFilters::toQuery` : la vue par
 * défaut et les filtres inactifs sont absents. La page n'en fait pas partie :
 * tout changement repart de la première.
 */
export function ticketListQuery(filters: TicketListFilters): TicketListQuery {
    const query: TicketListQuery = {};

    if (filters.view !== TicketListView.Mine) {
        query.vue = filters.view;
    }

    if (filters.statuses.length > 0) {
        query.statut = filters.statuses.join(',');
    }

    if (filters.priorities.length > 0) {
        query.priorite = filters.priorities.join(',');
    }

    if (filters.teamId !== null) {
        query.equipe = filters.teamId;
    }

    if (filters.agentId !== null) {
        query.agent_id = filters.agentId;
    }

    if (filters.overdue) {
        query.en_retard = '1';
    }

    return query;
}

/** Un filtre est actif : la vue n'en est pas un (Q59). */
export function hasTicketFilter(filters: TicketListFilters): boolean {
    return Object.keys(ticketListQuery(filters)).some((key) => key !== 'vue');
}

/** « Effacer les filtres » garde la vue (Q59). */
export function clearedFilters(filters: TicketListFilters): TicketListFilters {
    return {
        view: filters.view,
        statuses: [],
        priorities: [],
        teamId: null,
        agentId: null,
        overdue: false,
    };
}

/** Coche ou décoche un statut, dans l'ordre de l'énumération. */
export function toggleStatus(
    statuses: readonly TicketStatus[],
    status: TicketStatus,
): TicketStatus[] {
    return toggleInOrder(statuses, status, Object.values(TicketStatus));
}

/** Coche ou décoche une priorité, dans l'ordre de l'énumération (Q69). */
export function toggleTicketPriority(
    priorities: readonly TicketPriority[],
    priority: TicketPriority,
): TicketPriority[] {
    return toggleInOrder(priorities, priority, Object.values(TicketPriority));
}

/** Changer d'équipe remet « Tous les agents » (Q59). */
export function filtersForTeam(
    filters: TicketListFilters,
    teamId: number | null,
): TicketListFilters {
    return { ...filters, teamId, agentId: null };
}
