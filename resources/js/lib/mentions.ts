// Mentions d'une note, d'un commentaire (Q64, Q74) ou d'une réponse (Q65, Q75),
// en fonctions pures. Les positions sont en unités UTF-16, comme les indices
// d'une chaîne JavaScript. Le serveur reste seul juge : il revérifie l'accès et
// le texte.

/**
 * Collègue ou participant proposé par le serveur ; `detail` distingue deux
 * homonymes. `token` est le texte à insérer, `@{name}` quand il manque.
 */
export type Mentionable = {
    id: number;
    name: string;
    token?: string;
    detail: string | null;
};

/** Mention choisie dans le menu, suivie tant que son texte n'est pas touché. */
export type DraftMention = {
    id: number;
    token: string;
    offset: number;
    length: number;
};

export type SentMention = Pick<DraftMention, 'id' | 'offset' | 'length'>;

export type MentionRange = { offset: number; length: number };

export type TextSegment = { text: string; mention: boolean };

/** `@` ouvert sous le curseur : sa place et ce qui est tapé après lui. */
export type MentionQuery = { start: number; query: string };

const WORD = /[\p{L}\p{N}_]/u;

// Les caractères que `TrimStrings` retire côté serveur (`Str::trim`) : un écart
// décalerait les positions.
const TRIMMED =
    '[\\u0000\\u0009-\\u000D\\u0020\\u0085\\u00A0\\u00AD\\u034F\\u061C\\u115F\\u1160\\u1680\\u17B4\\u17B5\\u180E\\u2000-\\u200F\\u2028\\u2029\\u202F\\u205F-\\u2065\\u206A-\\u206F\\u2800\\u3000\\u3164\\uFEFF\\uFFA0\\u{1D159}\\u{1D173}-\\u{1D17A}\\u{E0020}]';
const TRIM_START = new RegExp(`^${TRIMMED}+`, 'u');
const TRIM_END = new RegExp(`${TRIMMED}$`, 'u');

function lastCharacter(text: string): string {
    return Array.from(text.slice(-2)).pop() ?? '';
}

function firstCharacter(text: string): string {
    return Array.from(text.slice(0, 2))[0] ?? '';
}

/**
 * Le menu s'ouvre sur un `@` en début de texte ou après un caractère qui n'est
 * ni une lettre, ni un chiffre, ni `_`. Il ne rouvre ni sur `dismissedAt`, le
 * `@` fermé par Échap ou déjà choisi, ni sur le `@` d'une mention encore suivie.
 */
export function mentionQuery(
    text: string,
    caret: number,
    dismissedAt: number | null,
    mentions: MentionRange[] = [],
): MentionQuery | null {
    const before = text.slice(0, caret);
    const start = before.lastIndexOf('@');

    if (
        start === -1 ||
        start === dismissedAt ||
        mentions.some(
            ({ offset, length }) => start >= offset && start < offset + length,
        )
    ) {
        return null;
    }

    const query = before.slice(start + 1);

    if (
        /^\s|\n/.test(query) ||
        WORD.test(lastCharacter(before.slice(0, start)))
    ) {
        return null;
    }

    return { start, query };
}

/** Pour comparer sans tenir compte de la casse ni des accents. */
export function fold(value: string): string {
    return value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
}

/**
 * Les `@` d'un texte posé tel quel à `offset` (réponse prédéfinie, Q77), à
 * passer à `mentionQuery` avec les mentions : le menu ne s'ouvre pas sur eux.
 */
export function atSigns(text: string, offset: number): MentionRange[] {
    return Array.from(text.matchAll(/@/g), (match) => ({
        offset: offset + match.index,
        length: 1,
    }));
}

/**
 * Sur une partie du nom ou du texte inséré (nom d'utilisateur), sans tenir
 * compte de la casse ni des accents.
 */
export function filterColleagues(
    colleagues: Mentionable[],
    query: string,
): Mentionable[] {
    const wanted = fold(query);

    return colleagues.filter((colleague) =>
        [colleague.name, colleague.token ?? ''].some((value) =>
            fold(value).includes(wanted),
        ),
    );
}

/**
 * Remplace le `@` tapé par le texte du choix, suivi d'un espace. Un texte sans
 * `@` (nom affiché) absorbe aussi les `@` placés juste devant : Telegram y
 * lirait le nom d'utilisateur d'un autre compte (Q75).
 */
export function insertMention(
    text: string,
    start: number,
    caret: number,
    colleague: Pick<Mentionable, 'id' | 'name' | 'token'>,
    mentions: DraftMention[],
): { text: string; caret: number; mentions: DraftMention[] } {
    const token = colleague.token ?? `@${colleague.name}`;
    let from = start;

    while (!token.startsWith('@') && text[from - 1] === '@') {
        from--;
    }

    const rest = text.slice(caret);
    const next =
        text.slice(0, from) +
        token +
        (rest.startsWith(' ') ? '' : ' ') +
        rest;
    const end = from + token.length + 1;

    return {
        text: next,
        caret: end,
        mentions: [
            ...shiftMentions(mentions, text, next, end),
            {
                id: colleague.id,
                token,
                offset: from,
                length: token.length,
            },
        ],
    };
}

/**
 * Suit les mentions à travers une modification : celles d'après sont décalées,
 * celles que la modification touche sont abandonnées. `caret`, placé à la fin
 * de ce qui a été saisi, lève l'ambiguïté entre deux caractères identiques.
 */
export function shiftMentions<T extends MentionRange>(
    mentions: T[],
    before: string,
    after: string,
    caret: number,
): T[] {
    const tail = after.slice(caret);
    let suffix = 0;
    let limit = Math.min(before.length, after.length);

    if (before.endsWith(tail)) {
        suffix = tail.length;
        limit = Math.min(caret, before.length - suffix);
    }

    let prefix = 0;

    while (prefix < limit && before[prefix] === after[prefix]) {
        prefix++;
    }

    if (!before.endsWith(tail)) {
        const rest = Math.min(before.length, after.length) - prefix;

        while (
            suffix < rest &&
            before[before.length - 1 - suffix] ===
                after[after.length - 1 - suffix]
        ) {
            suffix++;
        }
    }

    const changedUntil = before.length - suffix;
    const delta = after.length - before.length;

    return mentions.flatMap((mention) => {
        if (mention.offset + mention.length <= prefix) {
            return [mention];
        }

        if (mention.offset >= changedUntil) {
            return [{ ...mention, offset: mention.offset + delta }];
        }

        return [];
    });
}

/** Le texte tel que le serveur l'enregistre. */
export function trimLikeServer(text: string): string {
    const start = text.replace(TRIM_START, '');
    let end = start.length;

    // Depuis la fin, caractère par caractère : pas d'expression à rebours.
    while (end > 0) {
        const last = lastCharacter(start.slice(0, end));

        if (!TRIM_END.test(last)) {
            break;
        }

        end -= last.length;
    }

    return start.slice(0, end);
}

/**
 * Les mentions à envoyer avec `trimLikeServer(text)` : positions dans ce texte,
 * et seulement celles dont le texte est intact et ne touche aucun mot.
 */
export function mentionsToSend(
    text: string,
    mentions: DraftMention[],
): SentMention[] {
    const content = trimLikeServer(text);
    const removed = text.length - text.replace(TRIM_START, '').length;

    return [...mentions]
        .sort((a, b) => a.offset - b.offset)
        .flatMap(({ id, token, offset, length }) => {
            const start = offset - removed;
            const end = start + length;

            if (
                start < 0 ||
                content.slice(start, end) !== token ||
                WORD.test(lastCharacter(content.slice(0, start))) ||
                WORD.test(firstCharacter(content.slice(end)))
            ) {
                return [];
            }

            return [{ id, offset: start, length }];
        });
}

/**
 * Découpe un texte autour de ses mentions enregistrées ; une position
 * impossible est ignorée. Les morceaux recollés redonnent le texte.
 */
export function splitMentions(
    text: string,
    mentions: MentionRange[],
): TextSegment[] {
    const segments: TextSegment[] = [];
    let done = 0;

    for (const { offset, length } of [...mentions].sort(
        (a, b) => a.offset - b.offset,
    )) {
        if (offset < done || length <= 0 || offset + length > text.length) {
            continue;
        }

        if (offset > done) {
            segments.push({ text: text.slice(done, offset), mention: false });
        }

        segments.push({
            text: text.slice(offset, offset + length),
            mention: true,
        });
        done = offset + length;
    }

    if (done < text.length) {
        segments.push({ text: text.slice(done), mention: false });
    }

    return segments;
}

/** Annonce du nombre de collègues proposés, pour les lecteurs d'écran. */
export function mentionCountAnnouncement(count: number): string {
    return count === 1
        ? '1 collègue proposé'
        : `${count} collègues proposés`;
}

/** Même annonce pour les participants d'un groupe (Q75 §3). */
export function participantCountAnnouncement(count: number): string {
    return count === 1
        ? '1 participant proposé'
        : `${count} participants proposés`;
}

/** `aria-describedby` des seules erreurs affichées ; rien sans erreur. */
export function describedByErrors(
    errors: [id: string, message: string | null | undefined][],
): string | undefined {
    const ids = errors.filter(([, message]) => message).map(([id]) => id);

    return ids.length === 0 ? undefined : ids.join(' ');
}
