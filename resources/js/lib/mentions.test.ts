import { describe, expect, it } from 'vite-plus/test';
import {
    describedByErrors,
    filterColleagues,
    insertMention,
    mentionCountAnnouncement,
    mentionQuery,
    mentionsToSend,
    participantCountAnnouncement,
    shiftMentions,
    splitMentions,
    trimLikeServer,
} from './mentions';
import type { DraftMention, Mentionable } from './mentions';

const colleagues: Mentionable[] = [
    { id: 1, name: 'Fanja', detail: null },
    { id: 2, name: 'Fanja R.', detail: null },
    { id: 3, name: 'Hélène', detail: null },
];

const fanja = (offset: number): DraftMention => ({
    id: 1,
    token: '@Fanja',
    offset,
    length: 6,
});

describe('mentionQuery', () => {
    const at = (text: string, dismissed: number | null = null) =>
        mentionQuery(text, text.length, dismissed);

    it('opens on « @ » at the start or after a space or a sign', () => {
        expect(at('@')).toEqual({ start: 0, query: '' });
        expect(at('Vois avec @fan')).toEqual({ start: 10, query: 'fan' });
        expect(at('(@fan')).toEqual({ start: 1, query: 'fan' });
        expect(at('ligne\n@fan')).toEqual({ start: 6, query: 'fan' });
        expect(at('👍@fan')).toEqual({ start: 2, query: 'fan' });
        expect(at('@Fanja R')).toEqual({ start: 0, query: 'Fanja R' });
    });

    it('stays closed after a letter, a digit or « _ », and on a space or a new line', () => {
        expect(at('x@fan')).toBeNull();
        expect(at('é@fan')).toBeNull();
        expect(at('2@fan')).toBeNull();
        expect(at('a_@fan')).toBeNull();
        expect(at('@ fan')).toBeNull();
        expect(at('@fan\n')).toBeNull();
        expect(at('sans arobase')).toBeNull();
        expect(mentionQuery('@fan', 0, null)).toBeNull();
    });

    it('does not reopen the « @ » that was closed or chosen', () => {
        expect(at('@fan', 0)).toBeNull();
        expect(at('@fan et @he', 0)).toEqual({ start: 8, query: 'he' });
    });
});

describe('mentionQuery on a recorded mention', () => {
    const at = (text: string, mentions = [fanja(0)]) =>
        mentionQuery(text, text.length, null, mentions);

    it('ignores the « @ » of a mention still followed', () => {
        expect(at('@Fanja ')).toBeNull();
        expect(at('@Fanja R')).toBeNull();
        expect(at('@Fanja et @he')).toEqual({ start: 10, query: 'he' });
        expect(at('@Fanja', [])).toEqual({ start: 0, query: 'Fanja' });
    });

    it('opens again once the mention is cut', () => {
        const mentions = shiftMentions([fanja(0)], '@Fanja', '@Fanj', 5);

        expect(at('@Fanj', mentions)).toEqual({ start: 0, query: 'Fanj' });
    });
});

describe('filterColleagues', () => {
    it('matches a part of the name, ignoring case and accents', () => {
        expect(filterColleagues(colleagues, 'anj').map((c) => c.id)).toEqual([
            1, 2,
        ]);
        expect(filterColleagues(colleagues, 'HELE').map((c) => c.id)).toEqual([
            3,
        ]);
        expect(filterColleagues(colleagues, '')).toHaveLength(3);
        expect(filterColleagues(colleagues, 'zz')).toEqual([]);
    });
});

describe('insertMention', () => {
    it('replaces the query by the name and a space, and records its place', () => {
        const next = insertMention('👍 Vois @fa', 8, 11, colleagues[0], []);

        expect(next.text).toBe('👍 Vois @Fanja ');
        expect(next.caret).toBe(15);
        expect(next.mentions).toEqual([fanja(8)]);
    });

    it('keeps one space and shifts the mentions that follow', () => {
        const next = insertMention('@he puis @Fanja', 0, 3, colleagues[2], [
            fanja(9),
        ]);

        expect(next.text).toBe('@Hélène puis @Fanja');
        expect(next.caret).toBe(8);
        expect(next.mentions.map((m) => m.offset).sort((a, b) => a - b)).toEqual(
            [0, 13],
        );
    });
});

describe('shiftMentions', () => {
    const mentions = [fanja(5)];
    const before = 'Vois @Fanja vite';
    const shift = (after: string, caret: number) =>
        shiftMentions(mentions, before, after, caret);

    it('shifts what follows an edit and keeps what precedes it', () => {
        expect(shift('Ici : Vois @Fanja vite', 6)).toEqual([fanja(11)]);
        expect(shift('@Fanja vite', 0)).toEqual([fanja(0)]);
        expect(shift('Vois @Fanja très vite', 17)).toEqual([fanja(5)]);
        expect(shift('Vois @Fanja', 11)).toEqual([fanja(5)]);
    });

    it('drops the mention an edit touches', () => {
        expect(shift('Vois @Fanj vite', 10)).toEqual([]);
        expect(shift('Vois @Fan_ja vite', 10)).toEqual([]);
        expect(shift('Vois  vite', 5)).toEqual([]);
        expect(shift('', 0)).toEqual([]);
    });

    it('keeps a mention glued to a typed letter, for it may be restored', () => {
        expect(shift('Vois @Fanjaa vite', 12)).toEqual([fanja(5)]);
    });

    it('uses the caret between identical characters', () => {
        const same = [fanja(0)];

        expect(shiftMentions(same, '@Fanja', '@Fanja @Fanja', 7)).toEqual([
            fanja(7),
        ]);
    });
});

describe('trimLikeServer and mentionsToSend', () => {
    it('trims what Laravel trims', () => {
        expect(
            trimLikeServer(' \n\t\u200B\uFEFF\u200E a b \u00A0\u3000\u200B\n '),
        ).toBe('a b');
        expect(trimLikeServer('\0a\0b\0')).toBe('a\0b');
        expect(trimLikeServer(' \n ')).toBe('');
        expect(trimLikeServer('👍')).toBe('👍');
    });

    it('gives the positions in the trimmed text, in UTF-16 units', () => {
        const text = '\u200B\n  👍 Vois avec @Fanja, @inconnu  ';

        expect(mentionsToSend(text, [fanja(text.indexOf('@Fanja'))])).toEqual([
            { id: 1, offset: 13, length: 6 },
        ]);
        expect(trimLikeServer(text).slice(13, 19)).toBe('@Fanja');
    });

    it('leaves out an altered or glued mention', () => {
        expect(mentionsToSend('@Fanj ', [fanja(0)])).toEqual([]);
        expect(mentionsToSend('@Fanjaa', [fanja(0)])).toEqual([]);
        expect(mentionsToSend('x@Fanja', [fanja(1)])).toEqual([]);
        expect(mentionsToSend('@Fanja_', [fanja(0)])).toEqual([]);
        expect(mentionsToSend('@Fanja', [fanja(40)])).toEqual([]);
    });

    it('sends nothing for an « @ » that was only typed', () => {
        expect(mentionsToSend('@inconnu', [])).toEqual([]);
    });
});

describe('splitMentions', () => {
    const joined = (text: string, mentions: { offset: number; length: number }[]) =>
        splitMentions(text, mentions)
            .map((segment) => segment.text)
            .join('');

    it('isolates each mention, in order', () => {
        expect(
            splitMentions('👍 @Fanja !', [{ offset: 3, length: 6 }]),
        ).toEqual([
            { text: '👍 ', mention: false },
            { text: '@Fanja', mention: true },
            { text: ' !', mention: false },
        ]);
    });

    it('keeps the text whole, whatever the text and the positions', () => {
        const hostile = '<img src=x onerror=alert(1)> @<b>Zed</b> & « ok »';
        const positions = [
            { offset: 29, length: 11 },
            { offset: 0, length: 4 },
            { offset: 2, length: 4 },
            { offset: -1, length: 3 },
            { offset: 5, length: 0 },
            { offset: 500, length: 2 },
        ];

        expect(joined(hostile, positions)).toBe(hostile);
        expect(
            splitMentions(hostile, positions)
                .filter((segment) => segment.mention)
                .map((segment) => segment.text),
        ).toEqual(['<img', '@<b>Zed</b>']);
        expect(splitMentions('', [{ offset: 0, length: 1 }])).toEqual([]);
    });
});

describe('group participants', () => {
    const participants: Mentionable[] = [
        { id: 7, name: 'Lova Rabe', token: '@lova_tana', detail: null },
        { id: 8, name: 'Andry', token: 'Andry', detail: null },
    ];

    it('matches the name or the username', () => {
        const ids = (query: string) =>
            filterColleagues(participants, query).map((p) => p.id);

        expect(ids('rabe')).toEqual([7]);
        expect(ids('TANA')).toEqual([7]);
        expect(ids('andr')).toEqual([8]);
        expect(ids('')).toEqual([7, 8]);
    });

    it('inserts the text given by the server, with or without « @ »', () => {
        const named = insertMention('Salut @lo', 6, 9, participants[0], []);
        const unnamed = insertMention('Salut @an', 6, 9, participants[1], []);

        expect(named.text).toBe('Salut @lova_tana ');
        expect(unnamed.text).toBe('Salut Andry ');
        expect(unnamed.mentions).toEqual([
            { id: 8, token: 'Andry', offset: 6, length: 5 },
        ]);
        expect(mentionQuery(unnamed.text, unnamed.caret, 6)).toBeNull();
    });

    it('trims, shifts and checks a text without « @ » in UTF-16 units', () => {
        const andry = { id: 8, token: 'Andry', offset: 0, length: 5 };
        const prefix = '  👨‍👩‍👧 Merci\n';
        const text = `${prefix}Andry  `;
        const shifted = shiftMentions([andry], 'Andry  ', text, prefix.length);
        const sent = mentionsToSend(text, shifted);

        expect(sent).toEqual([{ id: 8, offset: 15, length: 5 }]);
        expect(trimLikeServer(text).slice(15, 20)).toBe('Andry');
        expect(mentionsToSend('Andrya', [andry])).toEqual([]);
        expect(mentionsToSend('xAndry', [{ ...andry, offset: 1 }])).toEqual([]);
    });

    it('absorbs any « @ » before a display name, never before a colleague or a username', () => {
        const unnamed = insertMention('Salut @@an', 7, 10, participants[1], []);

        expect(unnamed.text).toBe('Salut Andry ');
        expect(unnamed.caret).toBe(12);
        expect(unnamed.mentions).toEqual([
            { id: 8, token: 'Andry', offset: 6, length: 5 },
        ]);
        expect(insertMention('@@@', 2, 3, participants[1], []).text).toBe(
            'Andry ',
        );
        expect(insertMention('@@lo', 1, 4, participants[0], []).text).toBe(
            '@@lova_tana ',
        );
        expect(insertMention('@@fa', 1, 4, colleagues[0], []).text).toBe(
            '@@Fanja ',
        );
    });

    it('still sends a name typed after « @ », for the server to refuse', () => {
        const andry = { id: 8, token: 'Andry', offset: 1, length: 5 };

        expect(mentionsToSend('@Andry', [andry])).toEqual([
            { id: 8, offset: 1, length: 5 },
        ]);
    });

    it('counts the proposed participants', () => {
        expect(participantCountAnnouncement(1)).toBe('1 participant proposé');
        expect(participantCountAnnouncement(2)).toBe('2 participants proposés');
    });
});

describe('field texts', () => {
    it('counts the proposed colleagues', () => {
        expect(mentionCountAnnouncement(1)).toBe('1 collègue proposé');
        expect(mentionCountAnnouncement(3)).toBe('3 collègues proposés');
    });

    it('references the visible errors only', () => {
        expect(
            describedByErrors([
                ['a', 'Saisissez une note.'],
                ['b', undefined],
                ['c', 'Refus'],
            ]),
        ).toBe('a c');
        expect(describedByErrors([['a', undefined]])).toBeUndefined();
    });
});
