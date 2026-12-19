/**
 * Seul utilitaire de formatage des dates du frontend (E01-REQ-10).
 *
 * Le serveur envoie des dates ISO 8601 en UTC ; elles s'affichent dans le
 * fuseau partagé par Inertia (`app.displayTimezone`), selon EXPERIENCE.md
 * « Foundation » : « 09:41 », « Hier », « Lun. », puis « 12 déc. », et la
 * date complète au survol.
 */

const LOCALE = 'fr-FR';
const DAY_MS = 24 * 60 * 60 * 1000;

function parse(iso: string | null | undefined): Date | null {
    if (!iso) {
        return null;
    }

    const date = new Date(iso);

    return Number.isNaN(date.getTime()) ? null : date;
}

function isValidTimeZone(timeZone: string): boolean {
    try {
        new Intl.DateTimeFormat(LOCALE, { timeZone });

        return true;
    } catch {
        return false;
    }
}

/** Numéro de jour calendaire (jours depuis l'époque) dans le fuseau donné. */
function calendarDay(date: Date, timeZone: string): number {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(date);

    const value = (type: string): number =>
        Number(parts.find((part) => part.type === type)?.value);

    return Math.round(
        Date.UTC(value('year'), value('month') - 1, value('day')) / DAY_MS,
    );
}

function capitalize(text: string): string {
    return text.charAt(0).toLocaleUpperCase(LOCALE) + text.slice(1);
}

/**
 * Date courte relative à `now` : l'heure le jour même, « Hier » la veille,
 * le jour de la semaine abrégé dans les six derniers jours, sinon le jour
 * et le mois abrégé. Renvoie une chaîne vide pour une date invalide.
 */
export function formatRelative(
    iso: string | null | undefined,
    timeZone: string,
    now: Date | string = new Date(),
): string {
    const date = parse(iso);
    const reference = typeof now === 'string' ? parse(now) : now;

    if (!date || !reference || !isValidTimeZone(timeZone)) {
        return '';
    }

    const daysAgo =
        calendarDay(reference, timeZone) - calendarDay(date, timeZone);

    if (daysAgo === 0) {
        return new Intl.DateTimeFormat(LOCALE, {
            timeZone,
            hour: '2-digit',
            minute: '2-digit',
        }).format(date);
    }

    if (daysAgo === 1) {
        return 'Hier';
    }

    if (daysAgo > 1 && daysAgo < 7) {
        return capitalize(
            new Intl.DateTimeFormat(LOCALE, {
                timeZone,
                weekday: 'short',
            }).format(date),
        );
    }

    return new Intl.DateTimeFormat(LOCALE, {
        timeZone,
        day: 'numeric',
        month: 'short',
    }).format(date);
}

/**
 * Date complète, pour l'infobulle : « jeudi 1 janvier 2026 à 13:00 ».
 * Renvoie une chaîne vide pour une date invalide.
 */
export function formatFull(
    iso: string | null | undefined,
    timeZone: string,
): string {
    const date = parse(iso);

    if (!date || !isValidTimeZone(timeZone)) {
        return '';
    }

    return new Intl.DateTimeFormat(LOCALE, {
        timeZone,
        dateStyle: 'full',
        timeStyle: 'short',
    }).format(date);
}

/**
 * Heure seule dans le fuseau d'affichage : « 13:00 ». Renvoie une chaîne
 * vide pour une date invalide.
 */
export function formatTime(
    iso: string | null | undefined,
    timeZone: string,
): string {
    const date = parse(iso);

    if (!date || !isValidTimeZone(timeZone)) {
        return '';
    }

    return new Intl.DateTimeFormat(LOCALE, {
        timeZone,
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);
}

/**
 * Jour calendaire dans le fuseau d'affichage, « 2026-01-01 » : sert de clé
 * pour regrouper les messages d'un même jour. Chaîne vide si la date est
 * invalide.
 */
export function dayKey(
    iso: string | null | undefined,
    timeZone: string,
): string {
    const date = parse(iso);

    if (!date || !isValidTimeZone(timeZone)) {
        return '';
    }

    return new Intl.DateTimeFormat('en-CA', {
        timeZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(date);
}

/**
 * Séparateur de jour du fil (Q44 §6) : « Aujourd'hui », « Hier », sinon la
 * date complète du jour sans l'heure (« jeudi 1 janvier 2026 »). Les jours
 * se comptent dans le fuseau d'affichage. Chaîne vide si la date est invalide.
 */
export function formatDayLabel(
    iso: string | null | undefined,
    timeZone: string,
    now: Date | string = new Date(),
): string {
    const date = parse(iso);
    const reference = typeof now === 'string' ? parse(now) : now;

    if (!date || !reference || !isValidTimeZone(timeZone)) {
        return '';
    }

    const daysAgo =
        calendarDay(reference, timeZone) - calendarDay(date, timeZone);

    if (daysAgo === 0) {
        return "Aujourd'hui";
    }

    if (daysAgo === 1) {
        return 'Hier';
    }

    return new Intl.DateTimeFormat(LOCALE, {
        timeZone,
        dateStyle: 'full',
    }).format(date);
}

/**
 * Échéance d'un ticket (Q23, Q55 §6) : une date sans heure `AAAA-MM-JJ`,
 * affichée en date complète « 12 déc. 2026 ». Jamais décalée par le fuseau
 * d'affichage (INV-5) : le jour est lu tel quel, formaté en UTC. Chaîne vide
 * pour une date absente ou invalide.
 */
export function formatDueDate(date: string | null | undefined): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date ?? '');

    if (!match) {
        return '';
    }

    const [year, month, day] = [Number(match[1]), Number(match[2]), Number(match[3])];
    const value = new Date(Date.UTC(year, month - 1, day));

    // Refuse « 2026-02-30 » : le calendrier le ferait glisser au 2 mars.
    if (value.getUTCFullYear() !== year || value.getUTCMonth() !== month - 1 || value.getUTCDate() !== day) {
        return '';
    }

    return new Intl.DateTimeFormat(LOCALE, {
        timeZone: 'UTC',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(value);
}
