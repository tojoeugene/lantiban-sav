/**
 * Raccourcis clavier (Q71 §9-10) : quand une touche agit, et lesquels l'aide
 * « Raccourcis clavier » montre. Fonctions pures, sans DOM.
 */

/** `keys` : touches séparées par des espaces, « + » pour une combinaison. */
export type Shortcut = { keys: string; label: string };

export type ShortcutEvent = {
    key: string;
    ctrlKey: boolean;
    metaKey: boolean;
    altKey: boolean;
    defaultPrevented: boolean;
    target: unknown;
};

type TargetLike = {
    tagName?: string;
    isContentEditable?: boolean;
    closest?: (selectors: string) => unknown;
};

export const DIALOG_SELECTOR = '[role="dialog"], [role="alertdialog"]';

/** Une touche tapée dans un champ, un menu, une liste ou un dialogue. */
export function isTypingTarget(target: unknown): boolean {
    const element = target as TargetLike | null | undefined;

    if (typeof element?.closest !== 'function') {
        return false;
    }

    return (
        ['INPUT', 'TEXTAREA', 'SELECT'].includes(element.tagName ?? '') ||
        element.isContentEditable === true ||
        element.closest(
            `[role="combobox"], [role="listbox"], [role="menu"], ${DIALOG_SELECTOR}`,
        ) !== null
    );
}

/**
 * La touche en minuscules, ou null quand aucun raccourci ne doit agir : touche
 * déjà traitée ou combinée, saisie en cours, dialogue ouvert.
 */
export function shortcutKey(
    event: ShortcutEvent,
    dialogOpen: boolean,
): string | null {
    if (
        dialogOpen ||
        event.defaultPrevented ||
        event.ctrlKey ||
        event.metaKey ||
        event.altKey ||
        isTypingTarget(event.target)
    ) {
        return null;
    }

    return event.key.toLowerCase();
}

/** `A` n'ouvre le dialogue qu'à qui peut affecter l'élément ouvert (Q71 §9). */
export function canOpenAssignment(
    can: { assign?: boolean } | null | undefined,
): boolean {
    return can?.assign === true;
}

type ConversationRights = {
    reply?: boolean;
    addNote?: boolean;
    createTicket?: boolean;
    attachMessages?: boolean;
    assign?: boolean;
};

type TicketRights = { assign?: boolean; comment?: boolean };

const SEND: Shortcut = { keys: 'Ctrl + Entrée', label: 'envoyer' };
const ASSIGN: Shortcut = { keys: 'A', label: 'affecter' };

function conversationShortcuts(
    can: ConversationRights | undefined,
): Shortcut[] {
    const list: Shortcut[] = [
        { keys: 'J K', label: 'conversation suivante / précédente' },
    ];

    // Sans conversation ouverte, seules J et K agissent.
    if (can === undefined) {
        return list;
    }

    if (can.reply) {
        list.push({ keys: 'R', label: 'répondre' });
    }

    if (can.addNote) {
        list.push({ keys: 'N', label: 'note interne' });
    }

    if (can.createTicket || can.attachMessages) {
        list.push({ keys: 'S', label: 'sélectionner des messages' });
    }

    if (can.createTicket) {
        list.push({ keys: 'T', label: 'créer un ticket' });
    }

    if (can.assign) {
        list.push(ASSIGN);
    }

    list.push({ keys: ']', label: 'panneau de contexte' });

    if (can.reply || can.addNote) {
        list.push(SEND);
    }

    return list;
}

function ticketShortcuts(can: TicketRights | undefined): Shortcut[] {
    return [
        ...(can?.assign ? [ASSIGN] : []),
        ...(can?.comment ? [SEND] : []),
    ];
}

/** Les seuls raccourcis utiles à l'utilisateur sur cette page. */
export function availableShortcuts(
    component: string,
    props: Record<string, unknown>,
): Shortcut[] {
    let page: Shortcut[] = [];

    if (component === 'conversations/Index') {
        const conversation = props.conversation as
            { can: ConversationRights } | null | undefined;

        page = conversationShortcuts(conversation?.can);
    } else if (component === 'tickets/Show') {
        page = ticketShortcuts(props.can as TicketRights | undefined);
    }

    return [
        ...page,
        { keys: '?', label: 'afficher les raccourcis' },
        { keys: 'Échap', label: 'fermer / annuler' },
    ];
}
