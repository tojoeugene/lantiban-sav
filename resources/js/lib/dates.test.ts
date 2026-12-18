import { describe, expect, it } from 'vite-plus/test';
import { formatFull, formatRelative } from './dates';

const TZ = 'Indian/Antananarivo';
const DATE = '2026-01-01T10:00:00Z'; // jeudi 1er janvier 2026, 13:00 à Antananarivo

describe('formatRelative', () => {
    it('shows the time in the display timezone on the same day', () => {
        expect(formatRelative(DATE, TZ, new Date('2026-01-01T18:30:00Z'))).toBe(
            '13:00',
        );
    });

    it('uses the display timezone to decide the day', () => {
        // 22:00 UTC le 1er = 01:00 le 2 à Antananarivo : la veille du 3,
        // alors qu'en UTC ce serait l'avant-veille.
        expect(
            formatRelative('2026-01-01T22:00:00Z', TZ, new Date('2026-01-03T08:00:00Z')),
        ).toBe('Hier');
        expect(
            formatRelative('2025-12-31T22:00:00Z', TZ, new Date('2026-01-01T08:00:00Z')),
        ).toBe('01:00');
    });

    it('shows « Hier » for the day before', () => {
        expect(formatRelative(DATE, TZ, new Date('2026-01-02T05:00:00Z'))).toBe(
            'Hier',
        );
    });

    it('shows the abbreviated weekday earlier this week', () => {
        expect(formatRelative(DATE, TZ, new Date('2026-01-03T09:00:00Z'))).toBe(
            'Jeu.',
        );
        expect(formatRelative(DATE, TZ, new Date('2026-01-07T09:00:00Z'))).toBe(
            'Jeu.',
        );
    });

    it('shows the day and abbreviated month for older dates', () => {
        expect(formatRelative(DATE, TZ, new Date('2026-01-08T09:00:00Z'))).toBe(
            '1 janv.',
        );
        expect(
            formatRelative('2025-12-12T10:00:00Z', TZ, new Date(DATE)),
        ).toBe('12 déc.');
    });

    it('accepts an ISO string as the reference time', () => {
        expect(formatRelative(DATE, TZ, '2026-01-01T12:00:00Z')).toBe('13:00');
    });

    it('returns an empty string for an invalid date', () => {
        expect(formatRelative('pas une date', TZ)).toBe('');
        expect(formatRelative('', TZ)).toBe('');
        expect(formatRelative(null, TZ)).toBe('');
        expect(formatRelative(DATE, TZ, 'pas une date')).toBe('');
        expect(formatRelative(DATE, 'Pas/UnFuseau')).toBe('');
    });
});

describe('formatFull', () => {
    it('shows the full date and time in the display timezone', () => {
        expect(formatFull(DATE, TZ)).toBe('jeudi 1 janvier 2026 à 13:00');
    });

    it('returns an empty string for an invalid date', () => {
        expect(formatFull('pas une date', TZ)).toBe('');
        expect(formatFull(undefined, TZ)).toBe('');
    });
});
