import { describe, expect, it } from 'vite-plus/test';
import {
    CANNED_COPY,
    deleteCannedResponseText,
    filterCannedResponses,
    insertAt,
} from './cannedResponses';
import {
    atSigns,
    mentionQuery,
    mentionsToSend,
    shiftMentions,
} from './mentions';

const responses = [
    { id: 1, title: 'Accueil', content: 'Bonjour,\nnous regardons cela.' },
    { id: 2, title: 'Échange', content: 'Nous remplaçons le colis.' },
];

describe('filterCannedResponses', () => {
    it('gives every response, in the server order, without a filter', () => {
        expect(filterCannedResponses(responses, '')).toEqual(responses);
    });

    it('looks in the title and in the text, ignoring case and accents', () => {
        expect(filterCannedResponses(responses, 'echan')).toEqual([responses[1]]);
        expect(filterCannedResponses(responses, 'REMPLACONS')).toEqual([
            responses[1],
        ]);
        expect(filterCannedResponses(responses, 'regardons')).toEqual([
            responses[0],
        ]);
        expect(filterCannedResponses(responses, 'nous')).toEqual(responses);
    });

    it('gives nothing for no match or no response at all', () => {
        expect(filterCannedResponses(responses, 'facture')).toEqual([]);
        expect(filterCannedResponses([], '')).toEqual([]);
        expect(CANNED_COPY.empty).toBe('Aucune réponse prédéfinie.');
    });
});

describe('insertAt', () => {
    it('adds the text after what is typed, without any added space', () => {
        expect(insertAt('Bonjour, ', 9, 'nous arrivons.')).toEqual({
            text: 'Bonjour, nous arrivons.',
            caret: 23,
        });
    });

    it('adds the text at the caret in the middle and keeps everything typed', () => {
        expect(insertAt('Bonjour, merci', 8, 'nous')).toEqual({
            text: 'Bonjour,nous merci',
            caret: 12,
        });
    });

    it('keeps line breaks as stored and fills an empty field', () => {
        expect(insertAt('', 0, responses[0].content)).toEqual({
            text: 'Bonjour,\nnous regardons cela.',
            caret: 29,
        });
    });
});

describe('mentions around an inserted response', () => {
    const mention = { id: 7, token: '@lova', offset: 9, length: 5 };
    const before = 'Bonjour, @lova';

    it('keeps a chosen mention and shifts it when inserting before it', () => {
        const { text, caret } = insertAt(before, 0, 'Merci.');
        const shifted = shiftMentions([mention], before, text, caret);

        expect(shifted).toEqual([{ ...mention, offset: 15 }]);
        expect(mentionsToSend(text, shifted)).toEqual([
            { id: 7, offset: 15, length: 5 },
        ]);
    });

    it('sends as plain text a mention that the inserted text glues to a word (Q75 §5)', () => {
        const { text, caret } = insertAt(before, mention.offset, 'Merci');
        const shifted = shiftMentions([mention], before, text, caret);

        expect(text).toBe('Bonjour, Merci@lova');
        expect(shifted).toEqual([{ ...mention, offset: 14 }]);
        expect(mentionsToSend(text, shifted)).toEqual([]);
    });

    it('leaves a mention in place when inserting after it', () => {
        const { text, caret } = insertAt(before, before.length, ' merci');

        expect(shiftMentions([mention], before, text, caret)).toEqual([mention]);
    });

    it('never opens the menu on an inserted @, at its place in the draft', () => {
        const { text, caret } = insertAt('Ok ', 3, '@sav et @support');
        const quiet = atSigns('@sav et @support', caret - 16);

        expect(quiet).toEqual([
            { offset: 3, length: 1 },
            { offset: 11, length: 1 },
        ]);
        expect(mentionQuery(text, caret, null, quiet)).toBeNull();
        expect(mentionQuery(text, 7, null, quiet)).toBeNull();
        // Un « @ » tapé ensuite ouvre toujours le menu.
        expect(mentionQuery(`${text} @`, caret + 2, null, quiet)).toEqual({
            start: caret + 1,
            query: '',
        });
    });
});

describe('deleteCannedResponseText', () => {
    it('names the response', () => {
        expect(deleteCannedResponseText('Accueil')).toContain('« Accueil »');
    });
});
