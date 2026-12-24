import { login } from '@/routes';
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

/**
 * Événements d'une conversation ou de la liste : tous, sauf la coupure de
 * session et les notifications, que la coque seule écoute.
 */
export const CONVERSATION_EVENTS: readonly string[] = Object.values(
    RealtimeEvent,
).filter(
    (event) =>
        event !== RealtimeEvent.SessionTerminated &&
        event !== RealtimeEvent.NotificationCreated,
);

/** Props de la liste (lignes et compteur de la navigation). */
export const LIST_PROPS = ['conversations', 'navigation'] as const;

/** Props du fil ouvert (messages, en-tête qui change avec le statut, historique). */
export const THREAD_PROPS = ['thread', 'conversation', 'conversationHistory'] as const;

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
