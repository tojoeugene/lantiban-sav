import type { NamedRef, TicketTeamOption } from '@/types';

/** Valeur du menu « Agent » quand personne n'est choisi (Q55 §2). */
export const NO_AGENT = 'none';

export const NO_AGENT_LABEL = 'Personne en particulier';

export type AgentChoice = { value: string; label: string };

/**
 * Équipe présélectionnée dans « Nouveau ticket » (Q55 §2) : la première
 * équipe de l'utilisateur (les options arrivent triées par nom), aucune s'il
 * n'en a pas.
 */
export function defaultTeamId(options: readonly TicketTeamOption[]): number | null {
    return options.find((option) => option.mine)?.id ?? null;
}

/** Membres actifs de l'équipe choisie, dans l'ordre reçu (par nom). */
export function agentsForTeam(
    options: readonly TicketTeamOption[],
    teamId: number | null,
): NamedRef[] {
    return options.find((option) => option.id === teamId)?.members ?? [];
}

/**
 * Menu « Agent » (Q55 §2) : « Personne en particulier » d'abord, puis les
 * membres de l'équipe choisie. Changer d'équipe remet « Personne en
 * particulier » (`agentAfterTeamChange`).
 */
export function agentChoices(
    options: readonly TicketTeamOption[],
    teamId: number | null,
): AgentChoice[] {
    return [
        { value: NO_AGENT, label: NO_AGENT_LABEL },
        ...agentsForTeam(options, teamId).map((member) => ({
            value: String(member.id),
            label: member.name,
        })),
    ];
}

export function agentAfterTeamChange(): null {
    return null;
}
