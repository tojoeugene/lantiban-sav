import { dayKey, formatDayLabel } from '@/lib/dates';

export type DayGroup<T> = {
    key: string;
    label: string;
    messages: T[];
};

/**
 * Regroupe les messages d'un fil, déjà classés du plus ancien au plus récent,
 * par jour du fuseau d'affichage (Q44 §6). Seuls les messages consécutifs
 * d'un même jour se regroupent : l'ordre du fil n'est jamais modifié.
 */
export function groupByDay<T extends { sentAt: string }>(
    messages: T[],
    timeZone: string,
    now: Date | string = new Date(),
): DayGroup<T>[] {
    const groups: DayGroup<T>[] = [];

    for (const message of messages) {
        const key = dayKey(message.sentAt, timeZone);
        const last = groups[groups.length - 1];

        if (last !== undefined && last.key === key) {
            last.messages.push(message);

            continue;
        }

        groups.push({
            key,
            label: formatDayLabel(message.sentAt, timeZone, now),
            messages: [message],
        });
    }

    return groups;
}
