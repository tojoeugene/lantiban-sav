import { describe, expect, it } from 'vite-plus/test';
import {
    initialAssignment,
    ticketAssignLabels,
    unavailableAssigneeText,
    unavailableTicketAssigneeText,
    withTeam,
} from './assignments';
import type { TicketTeamOption } from '@/types';

const teams: TicketTeamOption[] = [
    { id: 4, name: 'Logistique', mine: true, members: [{ id: 20, name: 'Lova' }] },
    {
        id: 1,
        name: 'Support',
        mine: true,
        members: [
            { id: 10, name: 'Fanja' },
            { id: 11, name: 'Hery R.' },
        ],
    },
];

const support = { id: 1, name: 'Support' };
const hery = { id: 11, name: 'Hery R.' };

describe('initialAssignment', () => {
    it('preselects the current team and agent', () => {
        expect(
            initialAssignment({ team: support, assignee: hery }, teams),
        ).toEqual({ teamId: 1, agentId: 11, unavailable: null });
    });

    it('preselects nobody for a free conversation', () => {
        expect(
            initialAssignment({ team: support, assignee: null }, teams),
        ).toEqual({ teamId: 1, agentId: null, unavailable: null });
    });

    it('preselects nothing for a conversation without team', () => {
        expect(initialAssignment({ team: null, assignee: null }, teams)).toEqual(
            { teamId: null, agentId: null, unavailable: null },
        );
    });

    it('names the current assignee who is no longer proposed', () => {
        expect(
            initialAssignment(
                { team: support, assignee: { id: 99, name: 'Ancien Agent' } },
                teams,
            ),
        ).toEqual({ teamId: 1, agentId: null, unavailable: 'Ancien Agent' });
        expect(unavailableAssigneeText('Ancien Agent')).toBe(
            'Ancien Agent ne peut plus recevoir cette conversation.',
        );
    });

    it('does not preselect a team that is not proposed', () => {
        expect(
            initialAssignment(
                { team: { id: 9, name: 'Direction' }, assignee: hery },
                teams,
            ),
        ).toEqual({ teamId: null, agentId: null, unavailable: 'Hery R.' });
    });
});

describe('withTeam', () => {
    it('puts « Personne en particulier » back when the team changes', () => {
        expect(withTeam({ teamId: 1, agentId: 11 }, 4)).toEqual({
            teamId: 4,
            agentId: null,
        });
    });

    it('keeps the agent when the same team is chosen again', () => {
        expect(withTeam({ teamId: 1, agentId: 11 }, 1)).toEqual({
            teamId: 1,
            agentId: 11,
        });
    });
});

describe('ticket texts (Q71)', () => {
    it('says « Réaffecter » only when the ticket has an assignee', () => {
        expect(ticketAssignLabels(null)).toEqual({
            button: 'Affecter',
            title: 'Affecter le ticket',
        });
        expect(ticketAssignLabels(hery)).toEqual({
            button: 'Réaffecter',
            title: 'Réaffecter le ticket',
        });
    });

    it('preselects the ticket values and names an assignee no longer proposed', () => {
        expect(
            initialAssignment({ team: support, assignee: hery }, teams),
        ).toEqual({ teamId: 1, agentId: 11, unavailable: null });
        expect(unavailableTicketAssigneeText('Ancien Agent')).toBe(
            'Ancien Agent ne peut plus recevoir ce ticket.',
        );
    });
});
