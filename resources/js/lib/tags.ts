/**
 * Tags internes (F13, Q66, Q76) : choix des menus et textes. Fonctions pures,
 * sans DOM.
 */
import type { Tag } from '@/types/tags';

export const TAG_COPY = {
    empty: 'Aucun tag.',
    noOther: 'Aucun autre tag.',
    agentHint: 'Seuls les administrateurs et superviseurs créent des tags.',
    failed: "L'action n'a pas abouti. Réessayez.",
};

/** Tags que l'élément ne porte pas encore, dans l'ordre du serveur. */
export function availableTags(
    options: readonly Tag[],
    applied: readonly Tag[],
): Tag[] {
    const taken = new Set(applied.map((tag) => tag.id));

    return options.filter((tag) => !taken.has(tag.id));
}

/** Texte du menu « + Tag » sans choix à proposer, sinon null. */
export function tagMenuEmptyText(
    options: readonly Tag[],
    applied: readonly Tag[],
): string | null {
    if (options.length === 0) {
        return TAG_COPY.empty;
    }

    return availableTags(options, applied).length === 0 ? TAG_COPY.noOther : null;
}

/** Coche ou décoche un tag : toujours un nouveau tableau. */
export function toggleTagId(ids: readonly number[], id: number): number[] {
    return ids.includes(id)
        ? ids.filter((other) => other !== id)
        : [...ids, id];
}

/** Retire les tags choisis qui n'existent plus, après un rechargement des choix. */
export function knownTagIds(
    ids: readonly number[],
    options: readonly Tag[],
): number[] {
    const known = new Set(options.map((tag) => tag.id));

    return ids.filter((id) => known.has(id));
}

/** Confirmation de suppression, avec le nombre d'éléments concernés (Q76). */
export function deleteTagText(name: string, uses: number): string {
    if (uses === 0) {
        return 'Aucun élément ne porte ce tag.';
    }

    return uses === 1
        ? `Le tag ${name} sera retiré de l'élément qui le porte.`
        : `Le tag ${name} sera retiré des ${uses} éléments qui le portent.`;
}

/** Premier message d'un refus, pour le toast. */
export function tagError(errors: Record<string, string>): string {
    return Object.values(errors)[0] ?? TAG_COPY.failed;
}
