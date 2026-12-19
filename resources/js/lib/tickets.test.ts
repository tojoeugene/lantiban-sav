import { describe, expect, it } from 'vite-plus/test';
import {
    agentAfterTeamChange,
    agentChoices,
    agentsForTeam,
    defaultTeamId,
    NO_AGENT,
    NO_AGENT_LABEL,
} from './tickets';
import type { TicketTeamOption } from '@/types';

const options: TicketTeamOption[] = [
    { id: 3, name: 'Direction', mine: false, members: [{ id: 30, name: 'Mamy' }] },
    { id: 4, name: 'Logistique', mine: false, members: [] },
    {
        id: 1,
        name: 'Support',
        mine: true,
        members: [
            { id: 10, name: 'Hery R.' },
            { id: 11, name: 'Sophie' },
        ],
    },
];

describe('defaultTeamId', () => {
    it('picks the first team of the user', () => {
        expect(defaultTeamId(options)).toBe(1);
    });

    it('picks nothing when the user has no team', () => {
        expect(defaultTeamId(options.map((o) => ({ ...o, mine: false })))).toBeNull();
        expect(defaultTeamId([])).toBeNull();
    });
});

describe('agentsForTeam', () => {
    it('lists the members of the chosen team only', () => {
        expect(agentsForTeam(options, 1).map((m) => m.name)).toEqual(['Hery R.', 'Sophie']);
        expect(agentsForTeam(options, 3).map((m) => m.name)).toEqual(['Mamy']);
    });

    it('lists nobody for an unknown or missing team', () => {
        expect(agentsForTeam(options, 99)).toEqual([]);
        expect(agentsForTeam(options, null)).toEqual([]);
    });
});

describe('agentChoices', () => {
    it('starts with « Personne en particulier », then the members', () => {
        expect(agentChoices(options, 1)).toEqual([
            { value: NO_AGENT, label: NO_AGENT_LABEL },
            { value: '10', label: 'Hery R.' },
            { value: '11', label: 'Sophie' },
        ]);
    });

    it('offers only « Personne en particulier » for a team without member', () => {
        expect(agentChoices(options, 4)).toEqual([{ value: NO_AGENT, label: 'Personne en particulier' }]);
    });

    it('resets the agent when the team changes', () => {
        expect(agentAfterTeamChange()).toBeNull();
    });
});
