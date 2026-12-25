// Composeur d'une conversation (F07, F08) : deux modes, la réponse envoyée sur
// Telegram et la note interne qui n'en sort jamais. Les textes de l'interface
// vivent ici, une seule fois, pour le composeur, le fil et les tests.

import { nextTab } from '@/lib/tabs';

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

// Navigation clavier des onglets du composeur : la règle générale des onglets.
export function nextComposerMode(
    modes: ComposerMode[],
    current: ComposerMode,
    key: string,
): ComposerMode | null {
    return nextTab(modes, current, key);
}
