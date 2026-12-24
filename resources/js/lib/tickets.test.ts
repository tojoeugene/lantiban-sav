import { describe, expect, it } from 'vite-plus/test';
import {
    agentAfterTeamChange,
    agentChoices,
    agentsForTeam,
    defaultTeamForConversation,
    defaultTeamId,
    editTicketDefaults,
    LINKED_ONLY_HINT,
    NO_AGENT,
    NO_AGENT_LABEL,
    proposedCustomer,
    showsLinkedOnlyHint,
    TICKET_COMMENT_COPY,
    ticketStatusOptions,
} from './tickets';
import type { TicketDetail, TicketTeamOption } from '@/types';
import {
    MessageDirection,
    TicketPriority,
    TicketStatus,
    TicketStatusLabels,
} from '@/types/enums.generated';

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

describe('ticketStatusOptions', () => {
    it('lists the five statuses in enum order with the generated labels', () => {
        expect(ticketStatusOptions()).toEqual([
            { value: TicketStatus.New, label: TicketStatusLabels[TicketStatus.New] },
            { value: TicketStatus.Open, label: TicketStatusLabels[TicketStatus.Open] },
            { value: TicketStatus.Pending, label: TicketStatusLabels[TicketStatus.Pending] },
            { value: TicketStatus.Resolved, label: TicketStatusLabels[TicketStatus.Resolved] },
            { value: TicketStatus.Closed, label: TicketStatusLabels[TicketStatus.Closed] },
        ]);
        expect(ticketStatusOptions().map((option) => option.label)).toEqual([
            'Nouveau',
            'Ouvert',
            'En attente',
            'Résolu',
            'Fermé',
        ]);
    });
});

describe('editTicketDefaults', () => {
    const ticket: TicketDetail = {
        id: 7,
        number: 'SAV-000007',
        title: 'Compte pub suspendu',
        status: TicketStatus.Open,
        priority: TicketPriority.High,
        dueAt: '2026-12-20',
        team: { id: 1, name: 'Support' },
        assignee: null,
        description: 'Détail',
        customer: { id: 5, name: 'Boutique Analakely' },
        requester: null,
        createdAt: '2026-12-10T07:30:00Z',
        hasConversation: false,
        conversationId: null,
        overdue: false,
    };

    it('prefills the five editable fields', () => {
        expect(editTicketDefaults(ticket)).toEqual({
            title: 'Compte pub suspendu',
            description: 'Détail',
            priority: TicketPriority.High,
            due_at: '2026-12-20',
            customer_id: 5,
        });
    });

    it('uses an empty string for a missing description or due date, and no customer', () => {
        expect(
            editTicketDefaults({ ...ticket, description: null, dueAt: null, customer: null }),
        ).toEqual({
            title: 'Compte pub suspendu',
            description: '',
            priority: TicketPriority.High,
            due_at: '',
            customer_id: null,
        });
    });
});

describe('TICKET_COMMENT_COPY', () => {
    it('keeps the texts of the internal comments section (Q58)', () => {
        expect(TICKET_COMMENT_COPY).toEqual({
            title: 'Commentaires internes',
            subtitle: 'Jamais envoyés au client.',
            label: 'Ajouter un commentaire',
            placeholder:
                "Commentaire visible uniquement par l'équipe. Il ne sera jamais envoyé sur Telegram.",
            help: 'Ctrl + Entrée pour ajouter',
            submit: 'Ajouter le commentaire',
            empty: 'Aucun commentaire.',
        });
    });
});

describe('showsLinkedOnlyHint', () => {
    it('shows the Q60 hint only for a conversation the user does not see', () => {
        expect(showsLinkedOnlyHint({ hasConversation: true, conversationId: null })).toBe(true);
        expect(showsLinkedOnlyHint({ hasConversation: true, conversationId: 7 })).toBe(false);
        expect(showsLinkedOnlyHint({ hasConversation: false, conversationId: null })).toBe(false);
        expect(LINKED_ONLY_HINT).toBe(
            'Vous voyez uniquement les messages liés à ce ticket, pas le reste de la conversation.',
        );
    });
});
