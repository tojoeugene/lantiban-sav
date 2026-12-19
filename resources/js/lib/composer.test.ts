import { describe, expect, it } from 'vite-plus/test';
import {
    composerAllowsAttachment,
    composerCopy,
    composerModes,
    INTERNAL_NOTE_LABEL,
    nextComposerMode,
} from './composer';

describe('composerModes', () => {
    it('lists the reply tab before the note tab', () => {
        expect(composerModes({ reply: true, addNote: true })).toEqual([
            'reply',
            'note',
        ]);
    });

    it('keeps only the allowed modes', () => {
        expect(composerModes({ reply: true, addNote: false })).toEqual([
            'reply',
        ]);
        expect(composerModes({ reply: false, addNote: true })).toEqual([
            'note',
        ]);
        expect(composerModes({ reply: false, addNote: false })).toEqual([]);
    });

    it('opens on the first allowed mode', () => {
        expect(composerModes({ reply: false, addNote: true })[0]).toBe('note');
        expect(composerModes({ reply: true, addNote: true })[0]).toBe('reply');
    });
});

describe('composerCopy', () => {
    it('words the reply mode with the conversation title', () => {
        expect(composerCopy('reply', '@lova')).toEqual({
            tab: 'Répondre sur Telegram',
            placeholder: 'Écrire une réponse à @lova…',
            hint: 'Ctrl + Entrée pour envoyer',
            submit: 'Envoyer',
            ariaLabel: 'Réponse',
        });
    });

    it('reminds in the note mode that nothing reaches Telegram', () => {
        const copy = composerCopy('note', '@lova');

        expect(copy.tab).toBe('Note interne');
        expect(copy.placeholder).toBe(
            "Note visible uniquement par l'équipe. Elle ne sera jamais envoyée sur Telegram.",
        );
        expect(copy.hint).toBe('Ctrl + Entrée pour ajouter');
        expect(copy.submit).toBe('Ajouter la note');
        expect(copy.ariaLabel).toBe('Note interne');
    });

    it('does not use the title in the note mode', () => {
        expect(composerCopy('note', 'A')).toEqual(composerCopy('note', 'B'));
    });
});

describe('INTERNAL_NOTE_LABEL', () => {
    it('is the label shown on every note bubble', () => {
        expect(INTERNAL_NOTE_LABEL).toBe('Note interne · jamais envoyée au client');
    });
});

describe('nextComposerMode', () => {
    const both = ['reply', 'note'] as const;

    it('moves with the arrows and wraps around', () => {
        expect(nextComposerMode([...both], 'reply', 'ArrowRight')).toBe('note');
        expect(nextComposerMode([...both], 'note', 'ArrowRight')).toBe('reply');
        expect(nextComposerMode([...both], 'reply', 'ArrowLeft')).toBe('note');
        expect(nextComposerMode([...both], 'note', 'ArrowLeft')).toBe('reply');
    });

    it('jumps to the first and last tab', () => {
        expect(nextComposerMode([...both], 'note', 'Home')).toBe('reply');
        expect(nextComposerMode([...both], 'reply', 'End')).toBe('note');
    });

    it('ignores other keys and a mode that is not offered', () => {
        expect(nextComposerMode([...both], 'reply', 'a')).toBeNull();
        expect(nextComposerMode(['note'], 'reply', 'ArrowRight')).toBeNull();
        expect(nextComposerMode([], 'reply', 'Home')).toBeNull();
    });
});

describe('composerAllowsAttachment', () => {
    it('offers a file on a reply only, never on an internal note', () => {
        expect(composerAllowsAttachment('reply')).toBe(true);
        expect(composerAllowsAttachment('note')).toBe(false);
    });
});
