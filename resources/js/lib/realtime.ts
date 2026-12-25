import { login, workload } from '@/routes';
import { index as conversationsIndex } from '@/routes/conversations';
import { index as ticketsIndex } from '@/routes/tickets';
import { RealtimeEvent } from '@/types/enums.generated';

// Logique pure du temps réel (Q49), sans Vue ni Echo : testable avec des
// minuteries simulées. Le serveur n'envoie que des identifiants ; chaque
// événement ne fait que déclencher un rechargement partiel par les contrôleurs.

// Statut de connexion rapporté par Laravel Echo (`laravel-echo`).
export type EchoConnectionStatus =
    | 'connected'
    | 'disconnected'
    | 'connecting'
    | 'reconnecting'
    | 'failed';

/** Echo écoute un nom personnalisé (`broadcastAs`) précédé d'un point. */
export function echoEvent(name: string): string {
    return `.${name}`;
}

/** Événements d'un ticket (Q63 §2), sur les canaux de tickets et le canal personnel. */
export const TICKET_EVENTS: readonly string[] = Object.values(RealtimeEvent).filter(
    (event) => event.startsWith('ticket.'),
);

/**
 * Événements d'une conversation ou de la liste : tous, sauf ceux des tickets,
 * la coupure de session et les notifications, que la coque seule écoute.
 */
export const CONVERSATION_EVENTS: readonly string[] = Object.values(
    RealtimeEvent,
).filter(
    (event) =>
        event !== RealtimeEvent.SessionTerminated &&
        event !== RealtimeEvent.NotificationCreated &&
        !TICKET_EVENTS.includes(event),
);

/** Props de la liste (lignes et compteur de la navigation). */
export const LIST_PROPS = ['conversations', 'navigation'] as const;

/** Props du fil ouvert (messages, en-tête qui change avec le statut, historique). */
export const THREAD_PROPS = ['thread', 'conversation', 'conversationHistory'] as const;

/** Liste des tickets : les lignes et le compteur de la navigation. */
export const TICKET_LIST_PROPS = ['tickets', 'navigation'] as const;

/**
 * Détail d'un ticket. Jamais `assignmentTeams` ni `customerOptions` : les
 * dialogues les lisent à l'ouverture, les rafraîchir retirerait un choix en cours.
 */
export const TICKET_DETAIL_PROPS = [
    'ticket',
    'linkedMessages',
    'comments',
    'history',
    'can',
    'navigation',
] as const;

/** Tickets montrés par la conversation ouverte : pastilles et « Tickets de cette conversation ». */
export const CONVERSATION_TICKET_PROPS = [
    'conversationTickets',
    'thread',
    'navigation',
] as const;

/** Tableau de bord : chiffres, listes de travail et compteurs de la navigation (Q68). */
export const DASHBOARD_PROPS = ['tiles', 'lists', 'navigation'] as const;

/** Charge de l'équipe : lignes, tickets non affectés et compteurs de la navigation (Q22). */
export const WORKLOAD_PROPS = ['members', 'unassigned', 'navigation'] as const;

/**
 * Props à recharger quand un signal de ticket arrive (Q73 §6). La liste, le
 * tableau de bord, la charge et la conversation ouverte rechargent toujours : un ticket
 * peut y entrer. Le détail ne se recharge que pour son propre ticket ; sinon le
 * compteur seul.
 */
export function ticketSignalProps(
    component: string,
    {
        openTicketId = null,
        conversationOpen = false,
    }: { openTicketId?: number | null; conversationOpen?: boolean },
    signalTicketId: number,
): readonly string[] {
    if (component === 'tickets/Index') {
        return TICKET_LIST_PROPS;
    }

    if (component === 'Dashboard') {
        return DASHBOARD_PROPS;
    }

    if (component === 'Workload') {
        return WORKLOAD_PROPS;
    }

    if (component === 'tickets/Show' && openTicketId === signalTicketId) {
        return TICKET_DETAIL_PROPS;
    }

    if (component === 'conversations/Index' && conversationOpen) {
        return CONVERSATION_TICKET_PROPS;
    }

    return ['navigation'];
}

/** Ce que l'écran suit en direct, relu par le sondage de secours (Q63 §7). */
export function fallbackProps(component: string, conversationOpen: boolean): string[] {
    if (component === 'tickets/Index') {
        return [...TICKET_LIST_PROPS];
    }

    if (component === 'tickets/Show') {
        return [...TICKET_DETAIL_PROPS];
    }

    if (component === 'Dashboard') {
        return [...DASHBOARD_PROPS];
    }

    if (component === 'Workload') {
        return [...WORKLOAD_PROPS];
    }

    if (component === 'conversations/Index') {
        return [
            ...new Set([
                ...LIST_PROPS,
                ...(conversationOpen ? [...THREAD_PROPS, ...CONVERSATION_TICKET_PROPS] : []),
            ]),
        ];
    }

    return [];
}

export const LOST_ELEMENT_MESSAGE = "Cet élément n'est plus accessible.";

/**
 * Adresse de la liste d'un élément ouvert devenu introuvable (Q73 §3) : les
 * tickets sur la vue par défaut, les conversations avec leurs filtres et leur
 * page, la charge sans l'équipe quittée (Q79 §7). Nulle pour tout autre écran.
 */
export function lostElementUrl(pathname: string, search = ''): string | null {
    if (/^\/tickets\/\d+$/.test(pathname)) {
        return ticketsIndex.url();
    }

    if (pathname === workload.url()) {
        return workload.url();
    }

    if (!/^\/conversations\/\d+$/.test(pathname)) {
        return null;
    }

    const query = new URLSearchParams(search);

    // Propres à la conversation quittée : blocs du fil et recherche de client.
    query.delete('fil');
    query.delete('recherche_client');

    const kept = query.toString();

    return conversationsIndex.url() + (kept === '' ? '' : `?${kept}`);
}

export type ReloadScheduler = {
    request: (props: readonly string[]) => void;
    cancel: () => void;
};

/**
 * Regroupe les demandes de rechargement reçues pendant `delayMs` en un seul
 * appel, sur l'union des props demandées (Q49 §3).
 */
export function createReloadScheduler({
    reload,
    delayMs = 300,
}: {
    reload: (only: string[]) => void;
    delayMs?: number;
}): ReloadScheduler {
    const wanted = new Set<string>();
    let timer: ReturnType<typeof setTimeout> | null = null;

    return {
        request(props) {
            props.forEach((prop) => wanted.add(prop));

            if (timer !== null) {
                return;
            }

            timer = setTimeout(() => {
                const only = [...wanted];

                wanted.clear();
                timer = null;
                reload(only);
            }, delayMs);
        },
        cancel() {
            if (timer !== null) {
                clearTimeout(timer);
                timer = null;
            }

            wanted.clear();
        },
    };
}

export type Fallback = {
    status: (status: EchoConnectionStatus) => void;
    stop: () => void;
};

/**
 * Repli quand le temps réel est perdu (Q49 §6) : après `bannerDelayMs` hors
 * connexion, la bannière s'affiche et un rechargement part toutes les
 * `pollMs`. Au retour de la connexion, la bannière disparaît, le sondage
 * s'arrête et un rechargement immédiat rattrape les événements manqués.
 */
export function createFallback({
    reload,
    onBanner,
    bannerDelayMs = 3000,
    pollMs = 30000,
}: {
    reload: () => void;
    onBanner: (visible: boolean) => void;
    bannerDelayMs?: number;
    pollMs?: number;
}): Fallback {
    let bannerTimer: ReturnType<typeof setTimeout> | null = null;
    let poller: ReturnType<typeof setInterval> | null = null;
    let missedEvents = false;
    let wasConnected = false;

    function clearTimers(): void {
        if (bannerTimer !== null) {
            clearTimeout(bannerTimer);
            bannerTimer = null;
        }

        if (poller !== null) {
            clearInterval(poller);
            poller = null;
        }
    }

    return {
        status(status) {
            if (status === 'connected') {
                clearTimers();
                onBanner(false);

                // Un rechargement seulement s'il a pu manquer un événement.
                if (missedEvents) {
                    missedEvents = false;
                    reload();
                }

                wasConnected = true;

                return;
            }

            // Une connexion perdue après avoir été établie a pu manquer des événements.
            missedEvents ||= wasConnected;

            if (bannerTimer !== null || poller !== null) {
                return;
            }

            bannerTimer = setTimeout(() => {
                bannerTimer = null;
                missedEvents = true;
                onBanner(true);
                poller = setInterval(reload, pollMs);
            }, bannerDelayMs);
        },
        stop: clearTimers,
    };
}

/** Adresse de connexion après une coupure : porte le texte « compte désactivé ». */
export function deactivatedLoginUrl(): string {
    return login.url({ query: { compte: 'desactive' } });
}

/**
 * Coupure de session (Q49 §7, R30) : quitter tous les canaux, couper la
 * connexion, puis revenir à la connexion.
 */
export function handleSessionTerminated({
    leaveAll,
    disconnect,
    navigate,
}: {
    leaveAll: () => void;
    disconnect: () => void;
    navigate: (url: string) => void;
}): void {
    leaveAll();
    disconnect();
    navigate(deactivatedLoginUrl());
}

export type LostDecision = 'ignore' | 'wait' | 'leave' | 'default';

/**
 * Que faire d'une réponse d'erreur à un rechargement en direct (Q73 §3) :
 * `default` garde le comportement habituel, `ignore` la tait (l'utilisateur est
 * déjà ailleurs), `wait` attend la fin de sa visite ou de son envoi en cours,
 * pour ne pas l'interrompre, et `leave` ramène à la liste.
 */
export function lostElementDecision(
    status: number,
    requested: string,
    current: string,
    pending: boolean,
): LostDecision {
    if (status !== 404) {
        return 'default';
    }

    if (current !== requested) {
        return 'ignore';
    }

    if (lostElementUrl(requested) === null) {
        return 'default';
    }

    return pending ? 'wait' : 'leave';
}
