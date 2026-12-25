import { describe, expect, it } from 'vite-plus/test';
import {
    clearedConversationFilters,
    conversationListQuery,
    hasConversationFilter,
    prioritySummary,
    togglePriority,
} from './conversationList';
import type { ConversationFilters } from '@/types';
import {
    ConversationKind,
    ConversationPriority,
    ConversationStatus,
} from '@/types/enums.generated';

const none = clearedConversationFilters();

const all: ConversationFilters = {
    type: ConversationKind.Group,
    teamId: 3,
    agentId: 7,
    unassigned: true,
    status: ConversationStatus.Open,
    priorities: [ConversationPriority.High, ConversationPriority.Urgent],
};

describe('conversationListQuery', () => {
    it('writes nothing without filter', () => {
        expect(conversationListQuery(none)).toEqual({});
    });

    it('writes every active filter under the server keys', () => {
        expect(conversationListQuery(all)).toEqual({
            type: 'group',
            equipe: 3,
            agent_id: 7,
            non_affectees: '1',
            statut: 'open',
            priorite: 'high,urgent',
        });
    });
});

describe('filters', () => {
    it('shows « Effacer les filtres » for a status or priority filter alone', () => {
        expect(hasConversationFilter(none)).toBe(false);
        expect(
            hasConversationFilter({
                ...none,
                status: ConversationStatus.Closed,
            }),
        ).toBe(true);
        expect(
            hasConversationFilter({
                ...none,
                priorities: [ConversationPriority.Low],
            }),
        ).toBe(true);
    });

    it('clears the status and the priorities with the others', () => {
        expect(clearedConversationFilters()).toEqual({
            type: null,
            teamId: null,
            agentId: null,
            unassigned: false,
            status: null,
            priorities: [],
        });
    });

    it('toggles a priority in the enum order', () => {
        expect(
            togglePriority(
                [ConversationPriority.Urgent],
                ConversationPriority.Low,
            ),
        ).toEqual([ConversationPriority.Low, ConversationPriority.Urgent]);
        expect(
            togglePriority(
                [ConversationPriority.Low],
                ConversationPriority.Low,
            ),
        ).toEqual([]);
    });

    it('counts the chosen priorities on the menu button', () => {
        expect(prioritySummary([])).toBe('Priorité');
        expect(prioritySummary(all.priorities)).toBe('Priorité (2)');
    });
});
