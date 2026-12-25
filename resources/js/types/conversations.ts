import type { TicketBadge } from '@/types/tickets';
import type {
    AttachmentStatus,
    ConversationKind,
    ConversationPriority,
    ConversationStatus,
    MessageDirection,
    MessageType,
    SendStatus,
} from '@/types/enums.generated';

// Formes des props envoyées par ConversationPresenter et MessagePresenter.
// Les valeurs d'énumération viennent d'enums.generated.ts (AD-11).

export type NamedRef = {
    id: number;
    name: string;
};

export type ConversationRow = {
    id: number;
    title: string;
    kind: ConversationKind;
    topic: string | null;
    status: ConversationStatus;
    priority: ConversationPriority;
    unreadCount: number;
    lastMessageAt: string | null;
    lastMessage: { preview: string } | null;
    team: NamedRef | null;
    assignee: NamedRef | null;
};

export type ConversationPagination = {
    currentPage: number;
    lastPage: number;
    total: number;
    prevUrl: string | null;
    nextUrl: string | null;
};

export type ConversationFilters = {
    type: ConversationKind | null;
    teamId: number | null;
    agentId: number | null;
    unassigned: boolean;
    status: ConversationStatus | null;
    // Dans l'ordre de l'énumération.
    priorities: ConversationPriority[];
};

export type ConversationFilterOptions = {
    teams: NamedRef[];
    agents: NamedRef[];
};

export type ConversationParticipant = {
    // Fiche participant (F12) ; nul sans participant enregistré.
    id: number | null;
    name: string;
    username: string | null;
    telegramId: number;
    customers: NamedRef[];
};

export type ConversationMember = {
    id: number;
    name: string;
    username: string | null;
};

export type ConversationDetail = {
    id: number;
    title: string;
    kind: ConversationKind;
    topic: string | null;
    status: ConversationStatus;
    priority: ConversationPriority;
    team: NamedRef | null;
    assignee: NamedRef | null;
    bot: { name: string; username: string | null };
    participant: ConversationParticipant | null;
    members: ConversationMember[] | null;
    readOnly: boolean;
    can: {
        reply: boolean;
        addNote: boolean;
        update: boolean;
        linkCustomer: boolean;
        createTicket: boolean;
        attachMessages: boolean;
        assign: boolean;
        selfAssign: boolean;
    };
};

// Ligne de « Historique » du panneau de contexte : phrase construite par le serveur (Q70 §7).
export type ConversationHistoryEntry = {
    id: number;
    author: string | null;
    sentence: string;
    // Instant ISO 8601 UTC.
    at: string;
};

export type MessageAttachment = {
    id: number;
    status: AttachmentStatus;
    name: string | null;
    mimeType: string | null;
    size: number | null;
    previewable: boolean;
    notice: string | null;
};

export type ThreadMessage = {
    id: number;
    direction: MessageDirection;
    type: MessageType;
    author: string;
    sentAt: string;
    editedAt: string | null;
    content: string | null;
    notice: string | null;
    sendStatus: SendStatus | null;
    sendError: string | null;
    retryable: boolean;
    quotable: boolean;
    replyTo: { author: string; excerpt: string } | null;
    // Pastilles : tickets visibles liés au message, par numéro (Q56 §6).
    tickets: TicketBadge[];
    // Fiches liées à l'auteur d'un message entrant, pour proposer le client (Q56 §4).
    senderCustomers: NamedRef[];
    attachments: MessageAttachment[];
    // Noms à distinguer dans une note, en unités UTF-16 (R18, Q74).
    mentions: { offset: number; length: number }[];
};

// Limites du fichier joint à une réponse, envoyées avec le fil (Q48 §2, §3).
export type AttachmentRules = {
    maxSizeMb: number;
    accept: string;
};

export type ConversationThreadData = {
    messages: ThreadMessage[];
    hasPrevious: boolean;
    blocks: number;
};
