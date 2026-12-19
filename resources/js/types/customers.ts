import type { ConversationKind, ConversationStatus } from '@/types/enums.generated';
import type { ConversationPagination, NamedRef } from '@/types/conversations';

// Formes des props envoyées par CustomerPresenter (F12, Q50, Q54).

export type CustomerRow = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    identitiesCount: number;
};

export type CustomerList = {
    data: CustomerRow[];
    pagination: ConversationPagination;
};

export type CustomerDetail = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    notes: string | null;
};

export type CustomerIdentity = {
    id: number;
    name: string;
    username: string | null;
    telegramId: number;
};

export type ParticipantDetail = {
    id: number;
    telegramId: number;
    firstName: string | null;
    lastName: string | null;
    username: string | null;
    name: string;
};

export type ParticipantGroup = {
    id: number;
    title: string;
    left: boolean;
};

// Une conversation liée : nul pour la liste entière sans permission de les voir.
export type RelatedConversation = {
    id: number;
    title: string;
    kind: ConversationKind;
    topic: string | null;
    status: ConversationStatus;
    team: NamedRef | null;
    assignee: NamedRef | null;
    lastMessageAt: string | null;
};

// Fiche proposée par le dialogue « Lier à un client » (Q54 §3).
export type CustomerOption = {
    id: number;
    name: string;
    email: string | null;
};

export type CustomersCan = {
    manage: boolean;
};
