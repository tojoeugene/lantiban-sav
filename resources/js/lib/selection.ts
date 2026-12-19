import type { ThreadMessage } from '@/types';
import { MessageDirection } from '@/types/enums.generated';

/** Messages d'une action de ticket : de 1 à 50 (Q51 §6). */
export const MAX_SELECTION = 50;

/** Un message entrant ou une réponse se choisit ; jamais une note interne (Q51 §6). */
export function isSelectable(message: Pick<ThreadMessage, 'direction'>): boolean {
    return message.direction !== MessageDirection.Internal;
}

/**
 * Coche ou décoche un message. Au plafond, cocher un 51e est refusé : la
 * sélection est rendue telle quelle (Q56 §2).
 */
export function toggleSelected(ids: ReadonlySet<number>, id: number): Set<number> {
    const next = new Set(ids);

    if (next.has(id)) {
        next.delete(id);
    } else if (next.size < MAX_SELECTION) {
        next.add(id);
    }

    return next;
}

/** Texte de la barre de sélection (Q56 §2). */
export function selectionLabel(count: number): string {
    if (count <= 0) {
        return 'Aucun message sélectionné';
    }

    return count === 1
        ? '1 message sélectionné'
        : `${count} messages sélectionnés`;
}

/** Première ligne du dialogue « Ajouter à un ticket existant » (Q56 §5). */
export function messagesToAddLabel(count: number): string {
    return count === 1 ? '1 message à ajouter.' : `${count} messages à ajouter.`;
}

/** Titre de l'aperçu du dialogue de création (Q56 §4). */
export function linkedMessagesLabel(count: number): string {
    return `Messages liés (${count})`;
}

/**
 * Messages cochés, dans l'ordre du fil (Q56 §4). Un identifiant qui n'est plus
 * dans le fil est ignoré.
 */
export function inThreadOrder(
    messages: readonly ThreadMessage[],
    ids: ReadonlySet<number>,
): ThreadMessage[] {
    return messages.filter((message) => ids.has(message.id));
}

/** Identifiants gardés quand le fil change : ceux encore présents (Q56 §2). */
export function keepPresent(
    ids: ReadonlySet<number>,
    messages: readonly ThreadMessage[],
): Set<number> {
    const present = new Set(messages.map((message) => message.id));

    return new Set([...ids].filter((id) => present.has(id)));
}

/**
 * Première erreur sur les messages choisis : la clé `message_ids` ou l'une
 * des clés `message_ids.0`, `message_ids.1`… (Q56 §1).
 */
export function messageIdsError(
    errors: Readonly<Record<string, string | undefined>>,
): string | undefined {
    const key = Object.keys(errors).find(
        (name) => name === 'message_ids' || name.startsWith('message_ids.'),
    );

    return key === undefined ? undefined : errors[key];
}
