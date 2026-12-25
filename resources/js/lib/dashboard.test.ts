import { describe, expect, it } from 'vite-plus/test';
import {
    DASHBOARD_COPY,
    takenTicketLeft,
    TILE_LABELS,
    tileAlerts,
} from './dashboard';
import type { DashboardTileKey } from '@/types';

const keys = Object.keys(TILE_LABELS) as DashboardTileKey[];

describe('tiles', () => {
    it('keeps the labels of Q78', () => {
        expect(TILE_LABELS).toEqual({
            openConversations: 'Conversations ouvertes',
            unassignedConversations: 'Non affectées',
            urgentConversations: 'Urgentes',
            openTickets: 'Tickets ouverts',
            myOpenTickets: 'Mes tickets ouverts',
            myOverdueTickets: 'En retard',
            myUrgentTickets: 'Urgents',
            teamUnassignedTickets: 'Non affectés (équipe)',
        });
    });

    it('turns only the urgent and overdue figures red, and only above zero', () => {
        expect(keys.filter((key) => tileAlerts({ key, count: 2 }))).toEqual([
            'urgentConversations',
            'myOverdueTickets',
            'myUrgentTickets',
        ]);
        expect(keys.filter((key) => tileAlerts({ key, count: 0 }))).toEqual([]);
    });
});

describe('texts', () => {
    it('keeps the list and read-only texts of Q78', () => {
        expect(DASHBOARD_COPY).toMatchObject({
            seeAll: 'Tout voir',
            noTask: 'Aucune tâche en cours.',
            noConversation: 'Aucune conversation affectée.',
            noRequest: 'Aucune demande en cours.',
            noUnassigned: 'Aucun ticket non affecté.',
            readOnlyTitle: 'Lecture seule',
            readOnly:
                'Vous consultez les conversations et tickets de votre périmètre sans pouvoir agir.',
        });
    });
});

describe('takenTicketLeft', () => {
    it('is true once the taken ticket is no longer listed', () => {
        expect(takenTicketLeft(7, [{ id: 8 }])).toBe(true);
        expect(takenTicketLeft(7, [])).toBe(true);
    });

    it('waits while the ticket is listed, and ignores a removal nobody asked for', () => {
        expect(takenTicketLeft(7, [{ id: 7 }, { id: 8 }])).toBe(false);
        expect(takenTicketLeft(null, [])).toBe(false);
        expect(takenTicketLeft(7, undefined)).toBe(false);
    });
});
