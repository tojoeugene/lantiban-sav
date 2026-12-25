import { describe, expect, it } from 'vite-plus/test';
import {
    clearedFilters,
    filtersForTeam,
    hasTicketFilter,
    TICKET_LIST_COPY,
    ticketListQuery,
    toggleStatus,
    toggleTicketPriority,
} from './ticketList';
import { countedLabel } from './utils';
import type { TicketListFilters } from '@/types';
import {
    TicketListView,
    TicketListViewLabels,
    TicketPriority,
    TicketStatus,
} from '@/types/enums.generated';

const none: TicketListFilters = {
    view: TicketListView.Mine,
    statuses: [],
    priorities: [],
    teamId: null,
    agentId: null,
    overdue: false,
};

const all: TicketListFilters = {
    view: TicketListView.Team,
    statuses: [TicketStatus.New, TicketStatus.Open],
    priorities: [TicketPriority.High, TicketPriority.Urgent],
    teamId: 3,
    agentId: 7,
    overdue: true,
};

describe('ticketListQuery', () => {
    it('writes nothing for the default view without filter', () => {
        expect(ticketListQuery(none)).toEqual({});
    });

    it('writes the view and every active filter under the server keys', () => {
        expect(ticketListQuery(all)).toEqual({
            vue: 'mon-equipe',
            statut: 'new,open',
            priorite: 'high,urgent',
            equipe: 3,
            agent_id: 7,
            en_retard: '1',
        });
    });
});

describe('filters', () => {
    it('does not count the view as a filter', () => {
        expect(hasTicketFilter({ ...none, view: TicketListView.Team })).toBe(false);
        expect(hasTicketFilter({ ...none, overdue: true })).toBe(true);
    });

    it('keeps the view when the filters are cleared', () => {
        expect(clearedFilters(all)).toEqual({ ...none, view: TicketListView.Team });
    });

    it('toggles a status in the enum order', () => {
        expect(toggleStatus([TicketStatus.Closed], TicketStatus.New)).toEqual([
            TicketStatus.New,
            TicketStatus.Closed,
        ]);
        expect(toggleStatus([TicketStatus.New], TicketStatus.New)).toEqual([]);
    });

    it('toggles a priority in the enum order', () => {
        expect(toggleTicketPriority([TicketPriority.Urgent], TicketPriority.High)).toEqual([
            TicketPriority.High,
            TicketPriority.Urgent,
        ]);
        expect(toggleTicketPriority([TicketPriority.High], TicketPriority.High)).toEqual([]);
    });

    it('counts several priorities on the button and as a filter', () => {
        expect(countedLabel(TICKET_LIST_COPY.priority, 0)).toBe('Priorité');
        expect(countedLabel(TICKET_LIST_COPY.priority, 2)).toBe('Priorité (2)');
        expect(hasTicketFilter({ ...none, priorities: [TicketPriority.Low] })).toBe(true);
    });

    it('clears the agent when the team changes', () => {
        expect(filtersForTeam(all, 4)).toEqual({ ...all, teamId: 4, agentId: null });
    });
});

describe('texts', () => {
    it('keeps the texts of Q59', () => {
        expect(TICKET_LIST_COPY.empty).toBe("Aucun ticket pour l'instant.");
        expect(TICKET_LIST_COPY.noMatch).toBe('Aucun ticket ne correspond à ces filtres.');
        expect(TICKET_LIST_COPY.clear).toBe('Effacer les filtres');
    });

    it('labels the views in the server order', () => {
        expect(Object.values(TicketListView).map((view) => TicketListViewLabels[view])).toEqual([
            'Mes tickets',
            'Mes demandes',
            'Mon équipe',
            'Non affectés',
            'Tout mon périmètre',
            'Tous',
        ]);
    });
});
