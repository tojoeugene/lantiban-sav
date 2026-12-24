import { agentAfterTeamChange, agentsForTeam } from '@/lib/tickets';
import type { NamedRef, TicketTeamOption } from '@/types';

/** Équipe et responsable en place d'une conversation ou d'un ticket. */
export type AssignmentCurrent = {
    team: NamedRef | null;
    assignee: NamedRef | null;
};

/** Choix du dialogue « Affecter » (Q61, Q70, Q71). */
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
    current: AssignmentCurrent,
    teams: readonly TicketTeamOption[],
): InitialAssignment {
    const teamId =
        teams.find((team) => team.id === current.team?.id)?.id ?? null;
    const assignee = current.assignee;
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

export function unavailableTicketAssigneeText(name: string): string {
    return `${name} ne peut plus recevoir ce ticket.`;
}

/** Bouton et titre du dialogue d'un ticket : « Réaffecter » s'il a un responsable (Q71 §2). */
export function ticketAssignLabels(assignee: NamedRef | null): {
    button: string;
    title: string;
} {
    return assignee === null
        ? { button: 'Affecter', title: 'Affecter le ticket' }
        : { button: 'Réaffecter', title: 'Réaffecter le ticket' };
}
