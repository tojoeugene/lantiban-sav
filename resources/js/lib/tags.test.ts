import { describe, expect, it } from 'vite-plus/test';
import {
    availableTags,
    deleteTagText,
    knownTagIds,
    TAG_COPY,
    tagError,
    tagMenuEmptyText,
    toggleTagId,
} from './tags';

const options = [
    { id: 2, name: 'échange' },
    { id: 1, name: 'livraison' },
];

describe('availableTags', () => {
    it('keeps the server order and drops the applied tags', () => {
        expect(availableTags(options, [])).toEqual(options);
        expect(availableTags(options, [{ id: 2, name: 'échange' }])).toEqual([
            { id: 1, name: 'livraison' },
        ]);
    });
});

describe('tagMenuEmptyText', () => {
    it('tells apart no tag at all from no other tag', () => {
        expect(tagMenuEmptyText([], [])).toBe('Aucun tag.');
        expect(tagMenuEmptyText(options, options)).toBe('Aucun autre tag.');
        expect(tagMenuEmptyText(options, [])).toBeNull();
    });
});

describe('toggleTagId', () => {
    it('adds and removes an id without mutating the list', () => {
        const ids = [1];

        expect(toggleTagId(ids, 2)).toEqual([1, 2]);
        expect(toggleTagId(ids, 1)).toEqual([]);
        expect(ids).toEqual([1]);
    });
});

describe('knownTagIds', () => {
    it('drops a chosen tag deleted meanwhile', () => {
        expect(knownTagIds([1, 9, 2], options)).toEqual([1, 2]);
    });
});

describe('deleteTagText', () => {
    it('states how many elements lose the tag', () => {
        expect(deleteTagText('livraison', 0)).toBe(
            'Aucun élément ne porte ce tag.',
        );
        expect(deleteTagText('livraison', 1)).toBe(
            "Le tag livraison sera retiré de l'élément qui le porte.",
        );
        expect(deleteTagText('livraison', 3)).toBe(
            'Le tag livraison sera retiré des 3 éléments qui le portent.',
        );
    });
});

describe('tagError', () => {
    it('shows the first message of a refusal, else a generic one', () => {
        expect(tagError({ tag_id: 'Choisissez un tag de la liste.' })).toBe(
            'Choisissez un tag de la liste.',
        );
        expect(tagError({})).toBe(TAG_COPY.failed);
    });
});
