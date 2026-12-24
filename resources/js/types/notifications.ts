import type { ConversationPagination } from './conversations';

// Ce que `NotificationPresenter` envoie (F15, Q72) : la phrase est construite
// par le serveur et aucun identifiant d'élément ne sort.
export type NotificationItem = {
    id: number;
    text: string;
    detail: string | null;
    at: string;
    unread: boolean;
    canOpen: boolean;
};

export type NotificationList = {
    data: NotificationItem[];
    pagination: ConversationPagination;
};
