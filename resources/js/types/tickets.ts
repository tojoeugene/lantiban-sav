import type {
    ConversationPagination,
    NamedRef,
    ThreadMessage,
} from '@/types/conversations';
import type {
    TicketListView,
    TicketPriority,
    TicketStatus,
} from '@/types/enums.generated';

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

// Ligne de la liste des tickets (Q59) : les champs de la fiche en plus.
export type TicketListRow = TicketRow & {
    customer: NamedRef | null;
    requester: NamedRef | null;
    // Instant ISO 8601 UTC.
    createdAt: string;
    // « En retard » calculé par le serveur (AD-15).
    overdue: boolean;
};

export type TicketListFilters = {
    view: TicketListView;
    statuses: TicketStatus[];
    priority: TicketPriority | null;
    teamId: number | null;
    agentId: number | null;
    overdue: boolean;
};

export type TicketListFilterOptions = {
    views: TicketListView[];
    teams: NamedRef[];
    agents: NamedRef[];
};

export type TicketList = {
    data: TicketListRow[];
    pagination: ConversationPagination;
};

export type TicketDetail = TicketRow & {
    description: string | null;
    customer: NamedRef | null;
    requester: NamedRef | null;
    createdAt: string;
    hasConversation: boolean;
    // Conversation que l'utilisateur voit ; nul sinon (Q56 §8).
    conversationId: number | null;
    // « En retard » calculé par le serveur au chargement (Q57 §4, AD-15).
    overdue: boolean;
};

// Message lié du détail (Q60 §1) : les champs de lecture du fil, et eux seuls.
export type LinkedMessage = Pick<
    ThreadMessage,
    | 'id'
    | 'direction'
    | 'type'
    | 'author'
    | 'sentAt'
    | 'content'
    | 'notice'
    | 'replyTo'
    | 'attachments'
>;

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

// Droits du détail, de la politique du ticket (permission et périmètre).
export type TicketDetailCan = {
    update: boolean;
    changeStatus: boolean;
    comment: boolean;
    assign: boolean;
    // Faux dès que le ticket a un responsable.
    selfAssign: boolean;
};

// Ligne de « Historique » : la phrase est construite par le serveur (Q57 §6).
export type TicketHistoryEntry = {
    id: number;
    author: string | null;
    sentence: string;
    // Instant ISO 8601 UTC.
    at: string;
};

// Commentaire interne du fil (F09, R32, Q58) : le texte est affiché tel quel.
export type TicketComment = {
    id: number;
    author: string;
    body: string;
    // Noms à distinguer, en unités UTF-16 (R18, Q74).
    mentions: { offset: number; length: number }[];
    // Instant ISO 8601 UTC.
    at: string;
};

// Pastille d'un message du fil : un ticket visible lié au message (Q56 §6).
export type TicketBadge = {
    id: number;
    number: string;
    status: TicketStatus;
};

// « Tickets de cette conversation » : le nombre visible et les 50 plus récents (Q56 §7).
export type ConversationTicket = {
    id: number;
    number: string;
    title: string;
    status: TicketStatus;
};

export type ConversationTicketList = {
    total: number;
    data: ConversationTicket[];
};
