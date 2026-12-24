import { router, usePage } from '@inertiajs/vue3';
import { echo } from '@laravel/echo-vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { startEcho, stopEcho } from '@/lib/echo';
import {
    CONVERSATION_EVENTS,
    createFallback,
    createReloadScheduler,
    echoEvent,
    handleSessionTerminated,
    LIST_PROPS,
    THREAD_PROPS,
} from '@/lib/realtime';
import { notificationProps } from '@/lib/notifications';
import { RealtimeEvent } from '@/types/enums.generated';

// Temps réel de la coque et de la boîte de conversations (Q49). Le serveur ne
// diffuse que des identifiants : chaque événement déclenche un rechargement
// partiel par les contrôleurs, qui appliquent seuls le périmètre (INV-1).

/** Bannière « Connexion temps réel perdue » : partagée entre la coque et la page. */
const bannerVisible = ref(false);

/** Cloche des notifications ouverte : sa liste se recharge alors en direct. */
export const bellOpen = ref(false);

// Le sous-ensemble d'un canal Echo dont on se sert.
type ListeningChannel = {
    listen: (event: string, handler: () => void) => unknown;
    stopListening: (event: string, handler?: () => void) => unknown;
};

// Un seul rechargement en vol : un second, parti avant la fin du premier, peut
// arriver dans le désordre et afficher un état plus ancien. Les demandes
// reçues entre-temps se regroupent en un rechargement suivant.
let reloading = false;
let queuedProps: Set<string> | null = null;

/**
 * Rechargement asynchrone : il n'annule ni n'est annulé par l'envoi d'une
 * réponse ou une action en cours.
 */
export function reloadProps(only: readonly string[]): void {
    if (reloading) {
        queuedProps ??= new Set();
        only.forEach((prop) => queuedProps?.add(prop));

        return;
    }

    reloading = true;
    router.reload({
        only: [...only],
        async: true,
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
                    ...(page.component === 'conversations/Index'
                        ? [
                              ...LIST_PROPS,
                              ...(page.props.conversationChannel ? THREAD_PROPS : []),
                          ]
                        : []),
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
 * Page des conversations : suit la liste de l'équipe et la conversation
 * ouverte. Les événements de la liste rechargent la liste et le compteur ;
 * ceux de la conversation rechargent aussi le fil (un rechargement par
 * rafale de 300 ms, Q49 §3).
 */
export function useConversationRealtime(
    conversationChannel: () => string | null | undefined,
) {
    const page = usePage();
    const scheduler = createReloadScheduler({ reload: reloadProps });
    const onListEvent = () => scheduler.request(LIST_PROPS);
    const onConversationEvent = () =>
        scheduler.request([...LIST_PROPS, ...THREAD_PROPS]);

    // Canaux d'équipe suivis ; le canal personnel appartient à la coque (on
    // n'y retire que nos écouteurs) et la conversation ouverte se rejoint à part.
    const teamChannels = new Set<string>();
    let active = false;
    let userChannel: ListeningChannel | null = null;
    let openChannel: string | null = null;

    function listenAll(channel: ListeningChannel, handler: () => void): void {
        CONVERSATION_EVENTS.forEach((event) =>
            channel.listen(echoEvent(event), handler),
        );
    }

    // Listes suivies : une par équipe, plus les conversations sans équipe pour
    // l'accès global (Q49 §13).
    function followedLists(): string[] {
        const realtime = page.props.realtime;

        return [
            ...(realtime?.conversations ?? []),
            ...(realtime?.unrouted ? [realtime.unrouted] : []),
        ];
    }

    function syncTeams(): void {
        const wanted = new Set(followedLists());

        teamChannels.forEach((name) => {
            if (!wanted.has(name)) {
                echo().leave(name);
                teamChannels.delete(name);
            }
        });
        wanted.forEach((name) => {
            if (!teamChannels.has(name)) {
                listenAll(echo().private(name), onListEvent);
                teamChannels.add(name);
            }
        });
    }

    function syncConversation(next: string | null | undefined): void {
        if ((next ?? null) === openChannel) {
            return;
        }

        if (openChannel !== null) {
            echo().leave(openChannel);
        }

        openChannel = next ?? null;

        if (openChannel !== null) {
            listenAll(echo().private(openChannel), onConversationEvent);
        }
    }

    onMounted(() => {
        if (!startEcho()) {
            return;
        }

        active = true;

        const own = page.props.realtime?.user;

        if (own) {
            userChannel = echo().private(own);
            listenAll(userChannel, onListEvent);
        }

        syncTeams();
        syncConversation(conversationChannel());
    });

    watch(conversationChannel, (next) => {
        if (active) {
            syncConversation(next);
        }
    });
    watch(
        () => followedLists().join('|'),
        () => {
            if (active) {
                syncTeams();
            }
        },
    );

    onBeforeUnmount(() => {
        scheduler.cancel();

        if (!active) {
            return;
        }

        const own = userChannel;

        CONVERSATION_EVENTS.forEach((event) =>
            own?.stopListening(echoEvent(event), onListEvent),
        );
        userChannel = null;
        active = false;

        teamChannels.forEach((name) => echo().leave(name));
        teamChannels.clear();

        if (openChannel !== null) {
            echo().leave(openChannel);
            openChannel = null;
        }
    });
}

export { bannerVisible };
