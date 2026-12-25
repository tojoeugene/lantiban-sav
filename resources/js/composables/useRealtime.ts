import { router, usePage } from '@inertiajs/vue3';
import { echo } from '@laravel/echo-vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { startEcho, stopEcho } from '@/lib/echo';
import {
    CONVERSATION_EVENTS,
    createFallback,
    createReloadScheduler,
    DASHBOARD_PROPS,
    echoEvent,
    fallbackProps,
    handleSessionTerminated,
    LIST_PROPS,
    LOST_ELEMENT_MESSAGE,
    lostElementDecision,
    lostElementUrl,
    THREAD_PROPS,
    TICKET_EVENTS,
    ticketSignalProps,
    WORKLOAD_PROPS,
} from '@/lib/realtime';
import type { ReloadScheduler } from '@/lib/realtime';
import { notificationProps } from '@/lib/notifications';
import { RealtimeEvent } from '@/types/enums.generated';

// Temps réel de la coque, de la boîte de conversations et des tickets (Q49,
// Q63). Le serveur ne diffuse que des identifiants : chaque événement déclenche un rechargement
// partiel par les contrôleurs, qui appliquent seuls le périmètre (INV-1).

/** Bannière « Connexion temps réel perdue » : partagée entre la coque et la page. */
const bannerVisible = ref(false);

/** Cloche des notifications ouverte : sa liste se recharge alors en direct. */
export const bellOpen = ref(false);

// Charge d'un signal : des identifiants seulement (INV-4).
type Signal = { ticketId?: number };

// Le sous-ensemble d'un canal Echo dont on se sert.
type ListeningChannel = {
    listen: (event: string, handler: (signal: Signal) => void) => unknown;
    stopListening: (event: string, handler?: (signal: Signal) => void) => unknown;
};

// Un seul rechargement en vol : un second, parti avant la fin du premier, peut
// arriver dans le désordre et afficher un état plus ancien. Les demandes
// reçues entre-temps se regroupent en un rechargement suivant.
let reloading = false;
let queuedProps: Set<string> | null = null;
// Retour à la liste en cours : l'élément quitté n'est plus rechargé.
let leaving = false;
// Visite ou envoi de l'utilisateur en cours (non asynchrone).
let visitPending = false;
// Élément introuvable dont le retour à la liste attend la fin de cette visite.
let lostPath: string | null = null;

router.on('start', (event) => {
    if (!event.detail.visit.async) {
        visitPending = true;
    }
});

router.on('finish', (event) => {
    if (event.detail.visit.async) {
        return;
    }

    visitPending = false;
    // Différé : une visite qui en remplace une autre démarre juste après elle.
    setTimeout(leaveAfterVisit);
});

function leaveAfterVisit(): void {
    if (lostPath === null) {
        return;
    }

    const decision = lostElementDecision(404, lostPath, window.location.pathname, visitPending);

    if (decision === 'wait') {
        return;
    }

    const url = lostElementUrl(lostPath, window.location.search);

    lostPath = null;

    if (decision === 'leave' && url !== null) {
        leaveLostElement(url);
    }
}

// L'élément affiché n'est plus visible : sa liste le remplace, avec un seul message (Q73 §3).
function leaveLostElement(url: string): void {
    leaving = true;
    queuedProps = null;
    router.visit(url, {
        replace: true,
        onSuccess: () => {
            toast.info(LOST_ELEMENT_MESSAGE);
        },
        onFinish: () => {
            leaving = false;
        },
    });
}

/**
 * Rechargement asynchrone : il n'annule ni n'est annulé par l'envoi d'une
 * réponse ou une action en cours. Une erreur affichée survit ; « introuvable »
 * pour l'élément encore affiché ramène à sa liste.
 */
export function reloadProps(only: readonly string[]): void {
    if (leaving) {
        return;
    }

    if (reloading) {
        queuedProps ??= new Set();
        only.forEach((prop) => queuedProps?.add(prop));

        return;
    }

    reloading = true;

    const requested = window.location.pathname;

    router.reload({
        only: [...only],
        async: true,
        preserveErrors: true,
        onHttpException: (response) => {
            const decision = lostElementDecision(
                response.status,
                requested,
                window.location.pathname,
                visitPending,
            );

            if (decision === 'default') {
                return;
            }

            if (decision === 'wait') {
                lostPath = requested;
                queuedProps = null;
            }

            const url = lostElementUrl(requested, window.location.search);

            if (decision === 'leave' && url !== null) {
                leaveLostElement(url);
            }

            return false;
        },
        onFinish: () => {
            reloading = false;

            if (queuedProps !== null) {
                const next = [...queuedProps];

                queuedProps = null;
                reloadProps(next);
            }
        },
    });
}

/**
 * Coque de l'application (`AppSidebarLayout`) : ouvre la connexion, suit son
 * état pour la bannière et le repli par sondage, et coupe l'onglet quand le
 * compte est désactivé (Q49 §6, §7).
 */
export function useRealtimeShell() {
    const page = usePage();
    let unsubscribe: (() => void) | null = null;

    // Une rafale de notifications ne fait qu'un rechargement.
    const notifications = createReloadScheduler({ reload: reloadProps });
    const onNotification = () =>
        notifications.request(notificationProps(page.component, bellOpen.value));

    // Le sondage recharge ce que l'écran suit en direct.
    const fallback = createFallback({
        reload: () =>
            reloadProps([
                ...new Set([
                    ...fallbackProps(page.component, Boolean(page.props.conversationChannel)),
                    ...notificationProps(page.component, bellOpen.value),
                ]),
            ]),
        onBanner: (visible) => {
            bannerVisible.value = visible;
        },
    });

    function onSessionTerminated(): void {
        fallback.stop();
        bannerVisible.value = false;
        handleSessionTerminated({
            leaveAll: () => echo().leaveAllChannels(),
            disconnect: stopEcho,
            navigate: (url) => window.location.assign(url),
        });
    }

    onMounted(() => {
        // Sans clé de configuration, le temps réel est absent : repli par sondage.
        if (!startEcho()) {
            fallback.status('disconnected');

            return;
        }

        unsubscribe = echo().connector.onConnectionChange((status) =>
            fallback.status(status),
        );
        fallback.status(echo().connectionStatus());

        const ownChannel = page.props.realtime?.user;

        if (ownChannel) {
            echo()
                .private(ownChannel)
                .listen(echoEvent(RealtimeEvent.SessionTerminated), onSessionTerminated)
                .listen(echoEvent(RealtimeEvent.NotificationCreated), onNotification);
        }
    });

    // Changement de mise en page (déconnexion) : tout est quitté.
    onBeforeUnmount(() => {
        fallback.stop();
        notifications.cancel();
        bannerVisible.value = false;
        unsubscribe?.();
        stopEcho();
    });

    return { bannerVisible };
}

/**
 * Listes suivies par une page : les canaux d'équipe, rejoints et quittés au fil
 * des droits, et le canal personnel, qui appartient à la coque (on n'y retire
 * que nos écouteurs). La connexion est ouverte par `startEcho`.
 */
function useFollowedLists(
    events: readonly string[],
    handler: (signal: Signal) => void,
    followedLists: () => string[],
) {
    const page = usePage();
    const channels = new Set<string>();
    let active = false;
    let userChannel: ListeningChannel | null = null;

    function listenAll(channel: ListeningChannel): void {
        events.forEach((event) => channel.listen(echoEvent(event), handler));
    }

    function sync(): void {
        const wanted = new Set(followedLists());

        channels.forEach((name) => {
            if (!wanted.has(name)) {
                echo().leave(name);
                channels.delete(name);
            }
        });
        wanted.forEach((name) => {
            if (!channels.has(name)) {
                listenAll(echo().private(name));
                channels.add(name);
            }
        });
    }

    onMounted(() => {
        if (!startEcho()) {
            return;
        }

        active = true;

        const own = page.props.realtime?.user;

        if (own) {
            userChannel = echo().private(own);
            listenAll(userChannel);
        }

        sync();
    });

    watch(
        () => followedLists().join('|'),
        () => {
            if (active) {
                sync();
            }
        },
    );

    onBeforeUnmount(() => {
        if (!active) {
            return;
        }

        const own = userChannel;

        events.forEach((event) => own?.stopListening(echoEvent(event), handler));
        userChannel = null;
        active = false;

        channels.forEach((name) => echo().leave(name));
        channels.clear();
    });
}

/**
 * Tickets en direct (Q63) : suit les canaux de tickets des équipes et le canal
 * personnel. `open` dit ce qui est affiché ; la page des conversations passe
 * son ordonnanceur, pour qu'une rafale mêlée ne fasse qu'un rechargement.
 */
export function useTicketRealtime(
    open: () => { openTicketId?: number | null; conversationOpen?: boolean },
    scheduler: ReloadScheduler = createReloadScheduler({ reload: reloadProps }),
) {
    const page = usePage();

    useFollowedLists(
        TICKET_EVENTS,
        (signal) =>
            scheduler.request(
                ticketSignalProps(page.component, open(), signal.ticketId ?? 0),
            ),
        () => page.props.realtime?.tickets ?? [],
    );

    onBeforeUnmount(() => scheduler.cancel());
}

/**
 * Listes de conversations suivies : une par équipe, plus les conversations
 * sans équipe pour l'accès global (Q49 §13).
 */
function followedConversationLists(
    realtime: ReturnType<typeof usePage>['props']['realtime'],
): string[] {
    return [
        ...(realtime?.conversations ?? []),
        ...(realtime?.unrouted ? [realtime.unrouted] : []),
    ];
}

/**
 * Écran de chiffres : suit les conversations et les tickets. Une rafale, même
 * mêlée, ne fait qu'un rechargement des props données.
 */
function useFiguresRealtime(props: readonly string[]) {
    const page = usePage();
    const scheduler = createReloadScheduler({ reload: reloadProps });

    useFollowedLists(
        CONVERSATION_EVENTS,
        () => scheduler.request(props),
        () => followedConversationLists(page.props.realtime),
    );

    // Annule aussi l'ordonnanceur en quittant la page.
    useTicketRealtime(() => ({}), scheduler);
}

/** Tableau de bord : chiffres et listes de travail (Q68). */
export function useDashboardRealtime() {
    useFiguresRealtime(DASHBOARD_PROPS);
}

/** Charge de l'équipe : lignes et tickets non affectés (Q22, AD-5). */
export function useWorkloadRealtime() {
    useFiguresRealtime(WORKLOAD_PROPS);
}

/**
 * Page des conversations : suit la liste de l'équipe, la conversation ouverte
 * et les tickets. Les événements de la liste rechargent la liste et le
 * compteur ; ceux de la conversation rechargent aussi le fil (un rechargement
 * par rafale de 300 ms, Q49 §3).
 */
export function useConversationRealtime(
    conversationChannel: () => string | null | undefined,
) {
    const page = usePage();
    const scheduler = createReloadScheduler({ reload: reloadProps });
    const onListEvent = () => scheduler.request(LIST_PROPS);
    const onConversationEvent = () =>
        scheduler.request([...LIST_PROPS, ...THREAD_PROPS]);

    // La conversation ouverte se rejoint à part des listes.
    let active = false;
    let openChannel: string | null = null;

    useFollowedLists(CONVERSATION_EVENTS, onListEvent, () =>
        followedConversationLists(page.props.realtime),
    );

    useTicketRealtime(
        () => ({ conversationOpen: Boolean(conversationChannel()) }),
        scheduler,
    );

    function syncConversation(next: string | null | undefined): void {
        if ((next ?? null) === openChannel) {
            return;
        }

        if (openChannel !== null) {
            echo().leave(openChannel);
        }

        openChannel = next ?? null;

        if (openChannel !== null) {
            const channel: ListeningChannel = echo().private(openChannel);

            CONVERSATION_EVENTS.forEach((event) =>
                channel.listen(echoEvent(event), onConversationEvent),
            );
        }
    }

    onMounted(() => {
        if (!startEcho()) {
            return;
        }

        active = true;
        syncConversation(conversationChannel());
    });

    watch(conversationChannel, (next) => {
        if (active) {
            syncConversation(next);
        }
    });

    onBeforeUnmount(() => {
        if (!active) {
            return;
        }

        active = false;

        if (openChannel !== null) {
            echo().leave(openChannel);
            openChannel = null;
        }
    });
}

export { bannerVisible };
