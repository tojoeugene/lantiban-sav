import { describe, expect, it } from 'vite-plus/test';
import {
    dayKey,
    formatDayLabel,
    formatDueDate,
    formatFull,
    formatRelative,
    formatTime,
} from './dates';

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

describe('formatTime', () => {
    it('shows the time in the display timezone', () => {
        expect(formatTime(DATE, TZ)).toBe('13:00');
        expect(formatTime('2026-01-01T22:30:00Z', TZ)).toBe('01:30');
    });

    it('returns an empty string for an invalid date or timezone', () => {
        expect(formatTime('pas une date', TZ)).toBe('');
        expect(formatTime(null, TZ)).toBe('');
        expect(formatTime(DATE, 'Pas/UnFuseau')).toBe('');
    });
});

describe('dayKey', () => {
    it('is the calendar day in the display timezone, not in UTC', () => {
        expect(dayKey('2026-01-01T10:00:00Z', TZ)).toBe('2026-01-01');
        // 22:00 UTC le 1er = 01:00 le 2 à Antananarivo.
        expect(dayKey('2026-01-01T22:00:00Z', TZ)).toBe('2026-01-02');
        expect(dayKey('2026-01-01T22:00:00Z', 'UTC')).toBe('2026-01-01');
    });

    it('returns an empty string for an invalid date', () => {
        expect(dayKey('pas une date', TZ)).toBe('');
    });
});

describe('formatDayLabel', () => {
    const NOW = new Date('2026-01-03T08:00:00Z'); // 11:00 le 3 à Antananarivo

    it('says « Aujourd\'hui » and « Hier » by calendar day in the timezone', () => {
        expect(formatDayLabel('2026-01-03T05:00:00Z', TZ, NOW)).toBe("Aujourd'hui");
        expect(formatDayLabel('2026-01-02T10:00:00Z', TZ, NOW)).toBe('Hier');
        // 22:00 UTC le 2 = 01:00 le 3 à Antananarivo : aujourd'hui, pas hier.
        expect(formatDayLabel('2026-01-02T22:00:00Z', TZ, NOW)).toBe("Aujourd'hui");
        // 21:00 UTC le 1er = 00:00 le 2 : hier.
        expect(formatDayLabel('2026-01-01T21:00:00Z', TZ, NOW)).toBe('Hier');
        // 20:59 UTC le 1er = 23:59 le 1er : le jour d'avant hier, date complète.
        expect(formatDayLabel('2026-01-01T20:59:00Z', TZ, NOW)).toBe(
            'jeudi 1 janvier 2026',
        );
    });

    it('shows the full date without time for older days', () => {
        expect(formatDayLabel(DATE, TZ, NOW)).toBe('jeudi 1 janvier 2026');
        expect(formatDayLabel('2026-12-17T10:00:00Z', TZ, NOW)).toBe(
            'jeudi 17 décembre 2026',
        );
    });

    it('returns an empty string for an invalid date', () => {
        expect(formatDayLabel('pas une date', TZ, NOW)).toBe('');
        expect(formatDayLabel(DATE, 'Pas/UnFuseau', NOW)).toBe('');
    });
});

describe('formatDueDate', () => {
    it('shows the full date of a day, never shifted by a timezone', () => {
        expect(formatDueDate('2026-12-12')).toBe('12 déc. 2026');
        expect(formatDueDate('2026-01-01')).toBe('1 janv. 2026');
    });

    it('returns an empty string for a missing or invalid date', () => {
        expect(formatDueDate(null)).toBe('');
        expect(formatDueDate('')).toBe('');
        expect(formatDueDate('2026-02-30')).toBe('');
        expect(formatDueDate('12/12/2026')).toBe('');
        expect(formatDueDate('2026-12-12T10:00:00Z')).toBe('');
    });
});
