import { describe, expect, it } from 'vite-plus/test';
import {
    assignableMembers,
    highestTotal,
    loadLabel,
    loadSegments,
    noTeamText,
    pinnedTeamUrl,
    WORKLOAD_COLUMNS,
    WORKLOAD_COPY,
    WORKLOAD_STATE_LABELS,
    workloadAlert,
} from './workload';
import type { WorkloadMember } from '@/types';
import { RoleName } from '@/types/enums.generated';

function member(
    id: number,
    total: number,
    state: WorkloadMember['state'] = null,
): WorkloadMember {
    const cell = (count: number) => ({ count, url: `/tickets?agent_id=${id}` });

    return {
        id,
        name: `Membre ${id}`,
        role: RoleName.Agent,
        state,
        counts: {
            conversations: null,
            new: cell(total),
            open: cell(0),
            pending: cell(0),
            pressing: cell(0),
            overdue: cell(0),
            total: cell(total),
        },
    };
}

describe('load bar', () => {
    it('scales the segments on the most loaded member and draws none at zero', () => {
        const highest = highestTotal([member(1, 3), member(2, 8), member(3, 0)]);

        expect(highest).toBe(8);
        expect(
            loadSegments({ new: 2, open: 0, pending: 4 }, highest).map(
                ({ key, width }) => [key, width],
            ),
        ).toEqual([
            ['new', 25],
            ['pending', 50],
        ]);
    });

    it('stays empty without any ticket', () => {
        expect(highestTotal([])).toBe(0);
        expect(loadSegments({ new: 0, open: 0, pending: 0 }, 0)).toEqual([]);
    });

    it('says the three numbers, in the singular up to one', () => {
        expect(loadLabel({ new: 3, open: 2, pending: 1 })).toBe(
            '3 nouveaux, 2 ouverts, 1 en attente',
        );
        expect(loadLabel({ new: 1, open: 0, pending: 0 })).toBe(
            '1 nouveau, 0 ouvert, 0 en attente',
        );
    });
});

describe('rows', () => {
    it('offers only the active members in « Affecter à… » (E05-REQ-56)', () => {
        expect(
            assignableMembers([
                member(1, 0),
                member(2, 1, 'disabled'),
                member(3, 1, 'former'),
                member(4, 0),
            ]),
        ).toEqual([
            { id: 1, name: 'Membre 1' },
            { id: 4, name: 'Membre 4' },
        ]);
    });

    it('alerts on urgent and overdue tickets above zero only', () => {
        expect(workloadAlert('pressing', 1)).toBe(true);
        expect(workloadAlert('overdue', 2)).toBe(true);
        expect(workloadAlert('overdue', 0)).toBe(false);
        expect(workloadAlert('new', 9)).toBe(false);
    });

    it('keeps the texts and the columns of Q79', () => {
        expect(WORKLOAD_COLUMNS.map((column) => column.label)).toEqual([
            'Conversations',
            'Nouveaux',
            'Ouverts',
            'En attente',
            'Haute / urgente',
            'En retard',
        ]);
        expect(WORKLOAD_STATE_LABELS).toEqual({
            disabled: 'Compte désactivé',
            former: 'Ancien membre',
        });
        expect(WORKLOAD_COPY.noMember).toBe('Aucun membre dans cette équipe.');
        expect(WORKLOAD_COPY.allAssigned).toBe(
            "Tous les tickets de l'équipe sont affectés.",
        );
    });

    it('says why there is no team (E05-REQ-54)', () => {
        expect(noTeamText(false)).toBe("Vous n'êtes membre d'aucune équipe.");
        expect(noTeamText(true)).toBe("Aucune équipe pour l'instant.");
    });
});

describe('pinnedTeamUrl', () => {
    it('writes the shown team into an address that has none', () => {
        expect(pinnedTeamUrl('/charge', 3)).toBe('/charge?equipe=3');
    });

    it('changes nothing otherwise', () => {
        expect(pinnedTeamUrl('/charge?equipe=2', 3)).toBeNull();
        expect(pinnedTeamUrl('/charge', null)).toBeNull();
        expect(pinnedTeamUrl('/tickets', 3)).toBeNull();
    });
});
