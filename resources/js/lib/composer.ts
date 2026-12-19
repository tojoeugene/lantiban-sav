// Composeur d'une conversation (F07, F08) : deux modes, la réponse envoyée sur
// Telegram et la note interne qui n'en sort jamais. Les textes de l'interface
// vivent ici, une seule fois, pour le composeur, le fil et les tests.

export type ComposerMode = 'reply' | 'note';

export type ComposerCopy = {
    tab: string;
    placeholder: string;
    hint: string;
    submit: string;
    ariaLabel: string;
};

export const INTERNAL_NOTE_LABEL = 'Note interne · jamais envoyée au client';

// Modes proposés selon les droits, dans l'ordre des onglets : réponse, note.
export function composerModes(can: {
    reply: boolean;
    addNote: boolean;
}): ComposerMode[] {
    const modes: ComposerMode[] = [];

    if (can.reply) {
        modes.push('reply');
    }

    if (can.addNote) {
        modes.push('note');
    }

    return modes;
}

// Une note n'envoie jamais de fichier (Q48 §7) : « Joindre » n'existe que pour la réponse.
export function composerAllowsAttachment(mode: ComposerMode): boolean {
    return mode === 'reply';
}

export function composerCopy(mode: ComposerMode, title: string): ComposerCopy {
    if (mode === 'note') {
        return {
            tab: 'Note interne',
            placeholder:
                "Note visible uniquement par l'équipe. Elle ne sera jamais envoyée sur Telegram.",
            hint: 'Ctrl + Entrée pour ajouter',
            submit: 'Ajouter la note',
            ariaLabel: 'Note interne',
        };
    }

    return {
        tab: 'Répondre sur Telegram',
        placeholder: `Écrire une réponse à ${title}…`,
        hint: 'Ctrl + Entrée pour envoyer',
        submit: 'Envoyer',
        ariaLabel: 'Réponse',
    };
}

// Navigation clavier d'une liste d'onglets (WAI-ARIA) : flèches gauche et
// droite en boucle, Début et Fin. Une autre touche ne déplace rien (null).
export function nextComposerMode(
    modes: ComposerMode[],
    current: ComposerMode,
    key: string,
): ComposerMode | null {
    const index = modes.indexOf(current);

    if (index === -1 || modes.length === 0) {
        return null;
    }

    switch (key) {
        case 'ArrowRight':
            return modes[(index + 1) % modes.length];
        case 'ArrowLeft':
            return modes[(index - 1 + modes.length) % modes.length];
        case 'Home':
            return modes[0];
        case 'End':
            return modes[modes.length - 1];
        default:
            return null;
    }
}
