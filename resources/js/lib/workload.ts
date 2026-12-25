import { workload } from '@/routes';
import type { WorkloadCounts, WorkloadMember } from '@/types';

// Charge de l'équipe (F17, Q69, Q79) : textes et règles d'affichage, sans Vue
// ni Inertia.

export const WORKLOAD_COPY = {
    title: "Charge de l'équipe",
    team: 'Équipe',
    member: 'Membre',
    load: 'Charge',
    noNumber: '—',
    unassigned: 'Tickets non affectés',
    assign: 'Affecter à…',
    noMember: 'Aucun membre dans cette équipe.',
    allAssigned: "Tous les tickets de l'équipe sont affectés.",
    ownTeamMissing: "Vous n'êtes membre d'aucune équipe.",
    noTeam: "Aucune équipe pour l'instant.",
} as const;

export const WORKLOAD_STATE_LABELS: Record<
    NonNullable<WorkloadMember['state']>,
    string
> = {
    disabled: 'Compte désactivé',
    former: 'Ancien membre',
};

/** Colonnes de nombres, dans l'ordre affiché ; « Charge » porte le total. */
export const WORKLOAD_COLUMNS: readonly {
    key: Exclude<keyof WorkloadCounts, 'total'>;
    label: string;
}[] = [
    { key: 'conversations', label: 'Conversations' },
    { key: 'new', label: 'Nouveaux' },
    { key: 'open', label: 'Ouverts' },
    { key: 'pending', label: 'En attente' },
    { key: 'pressing', label: 'Haute / urgente' },
    { key: 'overdue', label: 'En retard' },
];

/** « Haute / urgente » et « En retard » : couleur d'alerte au-dessus de zéro. */
export function workloadAlert(
    key: keyof WorkloadCounts,
    count: number,
): boolean {
    return count > 0 && (key === 'pressing' || key === 'overdue');
}

/** Segments de la barre, dans l'ordre affiché et dans la légende. */
export const LOAD_SEGMENTS = [
    { key: 'new', label: 'Nouveaux', class: 'bg-primary' },
    {
        key: 'open',
        label: 'Ouverts',
        class: 'border border-primary bg-primary-soft',
    },
    {
        key: 'pending',
        label: 'En attente',
        class: 'border border-warning bg-warning-soft',
    },
] as const;

export type LoadCounts = Record<(typeof LOAD_SEGMENTS)[number]['key'], number>;

/** Total du membre le plus chargé : l'échelle des barres. */
export function highestTotal(
    members: readonly Pick<WorkloadMember, 'counts'>[],
): number {
    return Math.max(0, ...members.map((member) => member.counts.total.count));
}

/** Largeurs en pourcentage du membre le plus chargé ; rien à zéro. */
export function loadSegments(
    counts: LoadCounts,
    highest: number,
): { key: keyof LoadCounts; class: string; width: number }[] {
    return LOAD_SEGMENTS.filter((segment) => counts[segment.key] > 0).map(
        (segment) => ({
            key: segment.key,
            class: segment.class,
            width: (counts[segment.key] / Math.max(highest, 1)) * 100,
        }),
    );
}

/** Texte de la barre : « 3 nouveaux, 2 ouverts, 1 en attente ». */
export function loadLabel(counts: LoadCounts): string {
    const plural = (count: number, word: string): string =>
        `${count} ${word}${count > 1 ? (word === 'nouveau' ? 'x' : 's') : ''}`;

    return [
        plural(counts.new, 'nouveau'),
        plural(counts.open, 'ouvert'),
        `${counts.pending} en attente`,
    ].join(', ');
}

/** « Affecter à… » ne propose que les membres actifs (R16). */
export function assignableMembers(
    members: readonly WorkloadMember[],
): { id: number; name: string }[] {
    return members
        .filter((member) => member.state === null)
        .map(({ id, name }) => ({ id, name }));
}

/** Sans équipe à montrer : la phrase dépend de ce que l'on peut suivre. */
export function noTeamText(followsEveryTeam: boolean): string {
    return followsEveryTeam
        ? WORKLOAD_COPY.noTeam
        : WORKLOAD_COPY.ownTeamMissing;
}

/**
 * Adresse qui porte l'équipe affichée quand elle ne la porte pas encore : un
 * rechargement en direct relit ainsi la même équipe, et répond « introuvable »
 * si elle sort du périmètre (Q79 §7). Nulle si rien n'est à changer.
 */
export function pinnedTeamUrl(
    url: string,
    teamId: number | null,
): string | null {
    const [pathname, search = ''] = url.split('?', 2);

    if (teamId === null || pathname !== workload.url()) {
        return null;
    }

    const query = new URLSearchParams(search);

    if (query.has('equipe')) {
        return null;
    }

    query.set('equipe', String(teamId));

    return `${pathname}?${query.toString()}`;
}
