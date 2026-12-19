import { configureEcho, echo } from '@laravel/echo-vue';

// Connexion Reverb (Q49 §8). Les variables VITE_REVERB_* viennent du `.env`
// généré au premier démarrage ; sans clé, le temps réel est absent et la
// bannière de repli prend le relais.

export function realtimeConfigured(): boolean {
    return Boolean(import.meta.env.VITE_REVERB_APP_KEY);
}

// Jeton CSRF de la session courante : le cookie `XSRF-TOKEN` est renouvelé à
// la connexion, une balise <meta> figée dans la page serait périmée.
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match?.[1] === undefined ? '' : decodeURIComponent(match[1]);
}

// Un rechargement au plus par minute : une session qui reste refusée ne doit
// pas faire tourner la page en boucle.
const RELOAD_KEY = 'sav.realtime.session-reload';

function reloadForSession(): void {
    const last = Number(window.sessionStorage.getItem(RELOAD_KEY) ?? 0);

    if (Date.now() - last < 60_000) {
        return;
    }

    window.sessionStorage.setItem(RELOAD_KEY, String(Date.now()));
    window.location.reload();
}

type Authorizer = {
    authorize: (
        socketId: string,
        callback: (
            error: Error | null,
            data: { auth: string; channel_data?: string } | null,
        ) => void,
    ) => void;
};

// Autorisation d'un canal privé par le serveur (route du framework, sans
// équivalent Wayfinder : elle vit dans vendor/).
function authorizer(channel: { name: string }): Authorizer {
    return {
        authorize(socketId, callback) {
            fetch('/broadcasting/auth', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({
                    socket_id: socketId,
                    channel_name: channel.name,
                }),
            })
                .then(async (response) => {
                    // Session perdue (401, 419) ou compte désactivé (redirection vers la
                    // connexion) : recharger la page applique la redirection normale.
                    if ([401, 419].includes(response.status) || response.redirected) {
                        reloadForSession();
                    }

                    if (!response.ok) {
                        throw new Error(`Channel authorization failed (${response.status}).`);
                    }

                    callback(null, await response.json());
                })
                .catch((error: unknown) => {
                    callback(
                        error instanceof Error ? error : new Error('Channel authorization failed.'),
                        null,
                    );
                });
        },
    };
}

let configured = false;
let running = false;

/** Ouvre la connexion (une fois configurée) ; sans clé, ne fait rien. */
export function startEcho(): boolean {
    if (!realtimeConfigured()) {
        return false;
    }

    if (!configured) {
        const env = import.meta.env;
        const port = Number(env.VITE_REVERB_PORT);

        configureEcho({
            broadcaster: 'reverb',
            key: env.VITE_REVERB_APP_KEY,
            wsHost: env.VITE_REVERB_HOST,
            wsPort: port,
            wssPort: port,
            forceTLS: (env.VITE_REVERB_SCHEME ?? 'https') === 'https',
            enabledTransports: ['ws', 'wss'],
            authorizer,
        });
        configured = true;
        running = true;
        // Crée l'instance, donc la connexion.
        echo();

        return true;
    }

    if (!running) {
        echo().connect();
        running = true;
    }

    return true;
}

/** Quitte tous les canaux et coupe la connexion (déconnexion, compte désactivé). */
export function stopEcho(): void {
    if (!configured || !running) {
        return;
    }

    running = false;
    echo().leaveAllChannels();
    echo().disconnect();
}
