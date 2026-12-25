import type { ConversationRow } from '@/types/conversations';
import type { TicketListRow } from '@/types/tickets';

// Formes des props `tiles` et `lists` de DashboardController (F17, Q68, Q78).

export type DashboardTileKey =
    | 'openConversations'
    | 'unassignedConversations'
    | 'urgentConversations'
    | 'openTickets'
    | 'myOpenTickets'
    | 'myOverdueTickets'
    | 'myUrgentTickets'
    | 'teamUnassignedTickets';

export type DashboardTile = {
    key: DashboardTileKey;
    count: number;
    // Liste dont le total est `count`, construite par le serveur.
    url: string;
};

export type DashboardList<Row> = {
    total: number;
    // « Tout voir ».
    url: string;
    rows: Row[];
};

export type DashboardConversationRow = Omit<
    ConversationRow,
    'lastMessageAt' | 'lastMessage'
>;

// Une liste nulle ne s'affiche pas à cet utilisateur.
export type DashboardLists = {
    tasks: DashboardList<TicketListRow> | null;
    conversations: DashboardList<DashboardConversationRow> | null;
    requests: DashboardList<TicketListRow> | null;
    unassigned:
        | (DashboardList<TicketListRow> & { canSelfAssign: boolean })
        | null;
};
