import { dayKey, formatDayLabel } from '@/lib/dates';
import { MessageDirection } from '@/types/enums.generated';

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

/**
 * Messages jamais vus d'un fil rechargé (Q49 §5) : un identifiant inconnu ET
 * plus grand que le dernier connu. Un bloc de messages précédents (anciens
 * identifiants) et un rechargement identique (sondage de repli) n'en donnent
 * aucun. `lastKnownId` nul : le fil était vide.
 */
export function unseenMessages<T extends { id: number }>(
    knownIds: ReadonlySet<number>,
    lastKnownId: number | null,
    messages: T[],
): T[] {
    return messages.filter(
        (message) =>
            !knownIds.has(message.id) &&
            (lastKnownId === null || message.id > lastKnownId),
    );
}

/**
 * Messages à annoncer : les entrants seulement. Les réponses et les notes sont
 * écrites par un agent (souvent le lecteur lui-même, qui voit déjà son envoi) ;
 * le fil ne dit pas si elles sont de lui, on ne les annonce donc pas.
 */
export function countAnnounceable(messages: { direction: string }[]): number {
    return messages.filter(
        (message) => message.direction === MessageDirection.Incoming,
    ).length;
}

export type ScrollMetrics = {
    scrollHeight: number;
    scrollTop: number;
    clientHeight: number;
};

/** Lecteur proche du bas du fil : les nouveaux messages le suivent. */
export function isNearBottom(
    { scrollHeight, scrollTop, clientHeight }: ScrollMetrics,
    thresholdPx = 80,
): boolean {
    return scrollHeight - scrollTop - clientHeight <= thresholdPx;
}

/** Annonce lue par les lecteurs d'écran (Q49 §5), vide sans message neuf. */
export function newMessagesAnnouncement(count: number): string {
    if (count <= 0) {
        return '';
    }

    return count === 1 ? '1 nouveau message' : `${count} nouveaux messages`;
}
