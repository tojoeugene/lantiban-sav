import { describe, expect, it } from 'vite-plus/test';
import {
    inThreadOrder,
    isSelectable,
    keepPresent,
    linkedMessagesLabel,
    MAX_SELECTION,
    messageIdsError,
    messagesToAddLabel,
    selectionLabel,
    toggleSelected,
} from './selection';
import type { ThreadMessage } from '@/types';
import { MessageDirection } from '@/types/enums.generated';

function message(id: number, direction: MessageDirection): ThreadMessage {
    return { id, direction } as ThreadMessage;
}

describe('isSelectable', () => {
    it('accepts incoming messages and replies, never an internal note', () => {
        expect(isSelectable({ direction: MessageDirection.Incoming })).toBe(true);
        expect(isSelectable({ direction: MessageDirection.Outgoing })).toBe(true);
        expect(isSelectable({ direction: MessageDirection.Internal })).toBe(false);
    });
});

describe('toggleSelected', () => {
    it('checks and unchecks without mutating the input', () => {
        const start = new Set([1]);
        const checked = toggleSelected(start, 2);

        expect([...checked]).toEqual([1, 2]);
        expect([...start]).toEqual([1]);
        expect([...toggleSelected(checked, 1)]).toEqual([2]);
    });

    it('refuses a 51st message but still unchecks at the cap', () => {
        const full = new Set(Array.from({ length: MAX_SELECTION }, (_, index) => index + 1));

        expect(toggleSelected(full, 999).size).toBe(MAX_SELECTION);
        expect(toggleSelected(full, 999).has(999)).toBe(false);
        expect(toggleSelected(full, 1).size).toBe(MAX_SELECTION - 1);
    });
});

describe('labels', () => {
    it('reads the selection bar states (Q56 §2)', () => {
        expect(selectionLabel(0)).toBe('Aucun message sélectionné');
        expect(selectionLabel(1)).toBe('1 message sélectionné');
        expect(selectionLabel(3)).toBe('3 messages sélectionnés');
    });

    it('reads the add dialog and the preview titles (Q56 §4, §5)', () => {
        expect(messagesToAddLabel(1)).toBe('1 message à ajouter.');
        expect(messagesToAddLabel(4)).toBe('4 messages à ajouter.');
        expect(linkedMessagesLabel(2)).toBe('Messages liés (2)');
    });
});

describe('inThreadOrder and keepPresent', () => {
    const thread = [
        message(5, MessageDirection.Incoming),
        message(6, MessageDirection.Outgoing),
        message(7, MessageDirection.Incoming),
    ];

    it('returns the checked messages in thread order whatever the click order', () => {
        expect(inThreadOrder(thread, new Set([7, 5])).map((m) => m.id)).toEqual([5, 7]);
    });

    it('drops the ids that left the thread and keeps the others', () => {
        expect([...keepPresent(new Set([5, 99]), thread)]).toEqual([5]);
    });
});

describe('messageIdsError', () => {
    it('returns the error of message_ids or of one of its items', () => {
        expect(messageIdsError({ message_ids: 'Choisissez au moins un message.' })).toBe(
            'Choisissez au moins un message.',
        );
        expect(messageIdsError({ title: 'x', 'message_ids.1': 'Refusé' })).toBe('Refusé');
        expect(messageIdsError({ title: 'x' })).toBeUndefined();
    });
});
