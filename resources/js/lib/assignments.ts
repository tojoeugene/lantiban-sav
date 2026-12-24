import { agentAfterTeamChange, agentsForTeam } from '@/lib/tickets';
import type { ConversationDetail, TicketTeamOption } from '@/types';

/** Choix du dialogue « Affecter la conversation » (Q61, Q70). */
export type AssignmentSelection = {
    teamId: number | null;
    agentId: number | null;
};

export type InitialAssignment = AssignmentSelection & {
    // Nom du responsable en place qui ne peut plus être choisi (Q70 §4).
    unavailable: string | null;
};

/**
 * Valeurs présélectionnées à l'ouverture : l'équipe et l'agent en place s'ils
 * sont proposés, sinon rien, et « Personne en particulier » avec le nom du
 * responsable qui n'est plus proposé.
 */
export function initialAssignment(
    conversation: Pick<ConversationDetail, 'team' | 'assignee'>,
    teams: readonly TicketTeamOption[],
): InitialAssignment {
    const teamId =
        teams.find((team) => team.id === conversation.team?.id)?.id ?? null;
    const assignee = conversation.assignee;
    const proposed =
        assignee !== null &&
        agentsForTeam(teams, teamId).some((member) => member.id === assignee.id);

    return {
        teamId,
        agentId: assignee !== null && proposed ? assignee.id : null,
        unavailable: assignee !== null && !proposed ? assignee.name : null,
    };
}

/** Changer d'équipe remet « Personne en particulier » (Q70 §4). */
export function withTeam(
    selection: AssignmentSelection,
    teamId: number,
): AssignmentSelection {
    return {
        teamId,
        agentId:
            teamId === selection.teamId
                ? selection.agentId
                : agentAfterTeamChange(),
    };
}

export function unavailableAssigneeText(name: string): string {
    return `${name} ne peut plus recevoir cette conversation.`;
}
