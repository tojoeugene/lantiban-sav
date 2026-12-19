import type { NamedRef, ConversationPagination } from '@/types/conversations';
import type { TicketPriority, TicketStatus } from '@/types/enums.generated';

// Formes des props envoyées par TicketPresenter (F09, F10, Q55).

export type TicketRow = {
    id: number;
    number: string;
    title: string;
    status: TicketStatus;
    priority: TicketPriority;
    // Date sans heure `AAAA-MM-JJ` (INV-5).
    dueAt: string | null;
    team: NamedRef | null;
    assignee: NamedRef | null;
};

export type TicketList = {
    data: TicketRow[];
    pagination: ConversationPagination;
};

export type TicketDetail = TicketRow & {
    description: string | null;
    customer: NamedRef | null;
    requester: NamedRef | null;
    createdAt: string;
    hasConversation: boolean;
};

export type TicketTeamOption = {
    id: number;
    name: string;
    // L'utilisateur est membre de cette équipe.
    mine: boolean;
    members: NamedRef[];
};

export type TicketsCan = {
    create: boolean;
};
