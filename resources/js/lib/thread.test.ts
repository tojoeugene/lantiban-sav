import { describe, expect, it } from 'vite-plus/test';
import {
    countAnnounceable,
    groupByDay,
    isNearBottom,
    newMessagesAnnouncement,
    unseenMessages,
} from './thread';

const TZ = 'Indian/Antananarivo';
const NOW = new Date('2026-01-03T08:00:00Z');

function message(id: number, sentAt: string) {
    return { id, sentAt };
}

describe('groupByDay', () => {
    it('returns no group for no message', () => {
        expect(groupByDay([], TZ, NOW)).toEqual([]);
    });

    it('groups consecutive messages of the same day and keeps their order', () => {
        const groups = groupByDay(
            [
                message(1, '2026-01-01T08:00:00Z'),
                message(2, '2026-01-01T09:00:00Z'),
                message(3, '2026-01-02T09:00:00Z'),
                message(4, '2026-01-03T05:00:00Z'),
            ],
            TZ,
            NOW,
        );

        expect(groups.map((group) => group.label)).toEqual([
            'jeudi 1 janvier 2026',
            'Hier',
            "Aujourd'hui",
        ]);
        expect(
            groups.map((group) => group.messages.map((m) => m.id)),
        ).toEqual([[1, 2], [3], [4]]);
        expect(groups.map((group) => group.key)).toEqual([
            '2026-01-01',
            '2026-01-02',
            '2026-01-03',
        ]);
    });

    it('splits days at midnight in the display timezone, not in UTC', () => {
        // 20:59 UTC le 1er = 23:59 le 1er ; 21:00 UTC = 00:00 le 2.
        const groups = groupByDay(
            [
                message(1, '2026-01-01T20:59:00Z'),
                message(2, '2026-01-01T21:00:00Z'),
            ],
            TZ,
            NOW,
        );

        expect(groups).toHaveLength(2);
        expect(groups[0].messages.map((m) => m.id)).toEqual([1]);
        expect(groups[1].messages.map((m) => m.id)).toEqual([2]);
    });

    it('keeps two UTC days together when they are one day in the timezone', () => {
        // 22:00 UTC le 1er et 02:00 UTC le 2 : tous deux le 2 à Antananarivo.
        const groups = groupByDay(
            [
                message(1, '2026-01-01T22:00:00Z'),
                message(2, '2026-01-02T02:00:00Z'),
            ],
            TZ,
            NOW,
        );

        expect(groups).toHaveLength(1);
        expect(groups[0].key).toBe('2026-01-02');
    });
});

describe('unseenMessages', () => {
    const ids = (...values: number[]) => values.map((id) => ({ id }));
    const known = (...values: number[]) => new Set(values);

    it('returns the messages after the last known id', () => {
        expect(unseenMessages(known(1, 2, 3), 3, ids(1, 2, 3, 4, 5))).toEqual(ids(4, 5));
    });

    it('returns nothing for an identical reload, such as a fallback poll', () => {
        expect(unseenMessages(known(1, 2, 3), 3, ids(1, 2, 3))).toEqual([]);
    });

    it('returns nothing when only previous messages were prepended', () => {
        expect(unseenMessages(known(4, 5), 5, ids(1, 2, 3, 4, 5))).toEqual([]);
    });

    it('returns every message of a thread that was empty', () => {
        expect(unseenMessages(known(), null, ids(1, 2))).toEqual(ids(1, 2));
        expect(unseenMessages(known(), null, [])).toEqual([]);
    });
});

describe('countAnnounceable', () => {
    it('counts incoming messages only, never replies or notes', () => {
        expect(
            countAnnounceable([
                { direction: 'incoming' },
                { direction: 'outgoing' },
                { direction: 'internal' },
                { direction: 'incoming' },
            ]),
        ).toBe(2);
        expect(countAnnounceable([{ direction: 'outgoing' }])).toBe(0);
    });
});

describe('isNearBottom', () => {
    it('is near the bottom within 80 px, and not beyond', () => {
        expect(isNearBottom({ scrollHeight: 1000, scrollTop: 520, clientHeight: 400 })).toBe(true);
        expect(isNearBottom({ scrollHeight: 1000, scrollTop: 519, clientHeight: 400 })).toBe(false);
        expect(isNearBottom({ scrollHeight: 300, scrollTop: 0, clientHeight: 400 })).toBe(true);
    });
});

describe('newMessagesAnnouncement', () => {
    it('reads the count in French', () => {
        expect(newMessagesAnnouncement(0)).toBe('');
        expect(newMessagesAnnouncement(1)).toBe('1 nouveau message');
        expect(newMessagesAnnouncement(3)).toBe('3 nouveaux messages');
    });
});
