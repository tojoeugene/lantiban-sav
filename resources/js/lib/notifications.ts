// Logique pure des notifications (Q72), sans Vue ni Inertia.

/**
 * Props à recharger quand une notification arrive, change d'état ou que le
 * temps réel est perdu : le point de la navigation toujours, la liste de la
 * cloche seulement quand elle est ouverte, et celle de la page seulement sur
 * `/notifications`. Jamais la liste ni le fil d'une conversation : une saisie
 * en cours n'est pas touchée (E05-REQ-19).
 */
export function notificationProps(component: string, bellOpen: boolean): string[] {
    return [
        'navigation',
        ...(bellOpen ? ['notificationBell'] : []),
        ...(component === 'notifications/Index' ? ['notifications'] : []),
    ];
}
