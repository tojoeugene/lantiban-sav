import type { DashboardTile, DashboardTileKey } from '@/types';

// Tableau de bord (F17, Q68, Q78) : textes et règles d'affichage, sans Vue ni
// Inertia.

export const TILE_LABELS: Record<DashboardTileKey, string> = {
    openConversations: 'Conversations ouvertes',
    unassignedConversations: 'Non affectées',
    urgentConversations: 'Urgentes',
    openTickets: 'Tickets ouverts',
    myOpenTickets: 'Mes tickets ouverts',
    myOverdueTickets: 'En retard',
    myUrgentTickets: 'Urgents',
    teamUnassignedTickets: 'Non affectés (équipe)',
};

export const DASHBOARD_COPY = {
    title: 'Tableau de bord',
    tasks: 'Mes tâches',
    conversations: 'Mes conversations',
    requests: 'Mes demandes',
    unassigned: 'Non affectés dans mon équipe',
    seeAll: 'Tout voir',
    noTask: 'Aucune tâche en cours.',
    noConversation: 'Aucune conversation affectée.',
    noRequest: 'Aucune demande en cours.',
    noUnassigned: 'Aucun ticket non affecté.',
    readOnlyTitle: 'Lecture seule',
    readOnly:
        'Vous consultez les conversations et tickets de votre périmètre sans pouvoir agir.',
} as const;

const ALERT_TILES: readonly DashboardTileKey[] = [
    'urgentConversations',
    'myOverdueTickets',
    'myUrgentTickets',
];

/**
 * Les chiffres « urgent » et « en retard » passent au rouge au-dessus de zéro
 * seulement ; leur libellé ne change pas (la couleur n'est jamais seule).
 */
export function tileAlerts(tile: Pick<DashboardTile, 'key' | 'count'>): boolean {
    return tile.count > 0 && ALERT_TILES.includes(tile.key);
}

/**
 * Le ticket pris (« M'affecter », « Affecter à… ») a quitté la liste des tickets
 * non affectés : le focus peut aller au titre de la carte.
 */
export function takenTicketLeft(
    takenId: number | null,
    rows: readonly { id: number }[] | undefined,
): boolean {
    return (
        takenId !== null &&
        rows !== undefined &&
        !rows.some((row) => row.id === takenId)
    );
}
