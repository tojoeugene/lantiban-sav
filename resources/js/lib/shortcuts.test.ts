import { describe, expect, it } from 'vite-plus/test';
import {
    availableShortcuts,
    canOpenAssignment,
    isTypingTarget,
    shortcutKey,
} from './shortcuts';
import type { ShortcutEvent } from './shortcuts';

/** Élément factice : balise, et rôle d'un ancêtre éventuel. */
function element(tagName: string, role?: string, isContentEditable = false) {
    return {
        tagName,
        isContentEditable,
        closest: (selectors: string) =>
            role !== undefined && selectors.includes(`[role="${role}"]`)
                ? {}
                : null,
    };
}

function press(
    key: string,
    overrides: Partial<ShortcutEvent> = {},
): ShortcutEvent {
    return {
        key,
        ctrlKey: false,
        metaKey: false,
        altKey: false,
        defaultPrevented: false,
        target: element('BODY'),
        ...overrides,
    };
}

describe('isTypingTarget', () => {
    it.each(['INPUT', 'TEXTAREA', 'SELECT'])('is true in a %s', (tag) => {
        expect(isTypingTarget(element(tag))).toBe(true);
    });

    it.each(['combobox', 'listbox', 'menu', 'dialog', 'alertdialog'])(
        'is true inside a %s',
        (role) => {
            expect(isTypingTarget(element('BUTTON', role))).toBe(true);
        },
    );

    it('is true in an editable element', () => {
        expect(isTypingTarget(element('DIV', undefined, true))).toBe(true);
    });

    it('is false on a button, on the body, and without an element', () => {
        expect(isTypingTarget(element('BUTTON'))).toBe(false);
        expect(isTypingTarget(element('BODY'))).toBe(false);
        expect(isTypingTarget(null)).toBe(false);
        expect(isTypingTarget({})).toBe(false);
    });
});

describe('shortcutKey', () => {
    it.each([
        'j',
        'J',
        'k',
        'K',
        'r',
        'R',
        'n',
        'N',
        's',
        'S',
        't',
        'T',
        'a',
        'A',
        ']',
        '?',
        'Escape',
    ])('lets %s act outside a field, in lower case', (key) => {
        expect(shortcutKey(press(key), false)).toBe(key.toLowerCase());
    });

    it.each(['a', '?', 'j', 'Escape'])(
        'ignores %s in a field, a menu or an open dialog',
        (key) => {
            expect(
                shortcutKey(press(key, { target: element('TEXTAREA') }), false),
            ).toBeNull();
            expect(
                shortcutKey(
                    press(key, { target: element('DIV', 'menu') }),
                    false,
                ),
            ).toBeNull();
            expect(shortcutKey(press(key), true)).toBeNull();
        },
    );

    it.each(['ctrlKey', 'metaKey', 'altKey', 'defaultPrevented'] as const)(
        'ignores A with %s',
        (modifier) => {
            expect(
                shortcutKey(press('a', { [modifier]: true }), false),
            ).toBeNull();
        },
    );
});

describe('canOpenAssignment', () => {
    it('lets A open the dialog with the right to assign only', () => {
        expect(canOpenAssignment({ assign: true })).toBe(true);
        expect(canOpenAssignment({ assign: false })).toBe(false);
        expect(canOpenAssignment({})).toBe(false);
        expect(canOpenAssignment(undefined)).toBe(false);
    });
});

describe('availableShortcuts', () => {
    const keys = (component: string, props: Record<string, unknown>) =>
        availableShortcuts(component, props).map((shortcut) => shortcut.keys);

    it('lists what an agent can do on an open conversation', () => {
        const can = {
            reply: true,
            addNote: true,
            createTicket: true,
            attachMessages: true,
            assign: false,
        };

        expect(keys('conversations/Index', { conversation: { can } })).toEqual([
            'J K',
            'R',
            'N',
            'S',
            'T',
            ']',
            'Ctrl + Entrée',
            '?',
            'Échap',
        ]);
    });

    it('adds A for a supervisor on an open conversation', () => {
        const can = {
            reply: true,
            addNote: true,
            createTicket: true,
            attachMessages: true,
            assign: true,
        };

        expect(keys('conversations/Index', { conversation: { can } })).toEqual([
            'J K',
            'R',
            'N',
            'S',
            'T',
            'A',
            ']',
            'Ctrl + Entrée',
            '?',
            'Échap',
        ]);
    });

    it('lists only navigation for an observer on a conversation', () => {
        const can = {
            reply: false,
            addNote: false,
            createTicket: false,
            attachMessages: false,
            assign: false,
        };

        expect(keys('conversations/Index', { conversation: { can } })).toEqual([
            'J K',
            ']',
            '?',
            'Échap',
        ]);
    });

    it('lists J and K only without an open conversation', () => {
        expect(keys('conversations/Index', { conversation: null })).toEqual([
            'J K',
            '?',
            'Échap',
        ]);
    });

    it('lists A and Ctrl + Entrée for a supervisor on a ticket', () => {
        const can = { assign: true, comment: true };

        expect(keys('tickets/Show', { can })).toEqual([
            'A',
            'Ctrl + Entrée',
            '?',
            'Échap',
        ]);
    });

    it('lists neither for an observer on a ticket', () => {
        const can = { assign: false, comment: false };

        expect(keys('tickets/Show', { can })).toEqual(['?', 'Échap']);
    });

    it('lists only the common keys on the dashboard', () => {
        expect(keys('Dashboard', {})).toEqual(['?', 'Échap']);
    });
});
