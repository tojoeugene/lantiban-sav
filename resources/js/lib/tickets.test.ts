import { describe, expect, it } from 'vite-plus/test';
import {
    agentAfterTeamChange,
    agentChoices,
    agentsForTeam,
    defaultTeamForConversation,
    defaultTeamId,
    NO_AGENT,
    NO_AGENT_LABEL,
    proposedCustomer,
} from './tickets';
import type { TicketTeamOption } from '@/types';
import { MessageDirection } from '@/types/enums.generated';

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

describe('defaultTeamForConversation', () => {
    it('keeps the team of the conversation when it is offered', () => {
        expect(defaultTeamForConversation(options, 4)).toBe(4);
    });

    it('falls back to the first team of the user otherwise', () => {
        expect(defaultTeamForConversation(options, null)).toBe(1);
        expect(defaultTeamForConversation(options, 99)).toBe(1);
    });
});

describe('proposedCustomer', () => {
    const boutique = { id: 7, name: 'Boutique Analakely' };
    const incoming = (...senderCustomers: { id: number; name: string }[]) => ({
        direction: MessageDirection.Incoming,
        senderCustomers,
    });

    it('proposes the fiche shared by every incoming message', () => {
        expect(proposedCustomer([incoming(boutique), incoming(boutique)])).toEqual(boutique);
    });

    it('ignores replies', () => {
        const reply = { direction: MessageDirection.Outgoing, senderCustomers: [] };

        expect(proposedCustomer([incoming(boutique), reply])).toEqual(boutique);
    });

    it('proposes nothing without incoming message', () => {
        const reply = { direction: MessageDirection.Outgoing, senderCustomers: [] };

        expect(proposedCustomer([])).toBeNull();
        expect(proposedCustomer([reply])).toBeNull();
    });

    it('proposes nothing when an author has no fiche, several fiches, or the fiches differ', () => {
        expect(proposedCustomer([incoming(boutique), incoming()])).toBeNull();
        expect(proposedCustomer([incoming(boutique, { id: 8, name: 'Zèbre' })])).toBeNull();
        expect(proposedCustomer([incoming(boutique), incoming({ id: 8, name: 'Zèbre' })])).toBeNull();
    });
});
