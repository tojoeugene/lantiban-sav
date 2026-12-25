export type Tag = { id: number; name: string };

/** Ligne de `/admin/tags` : utilisations dans toute l'entreprise (Q76). */
export type AdminTag = Tag & { uses: number };

/** Segment d'adresse d'un élément qui porte des tags. */
export type TagElement = 'conversations' | 'tickets' | 'clients' | 'participants';
