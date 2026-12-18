import type { BotStatus, RoleName } from '@/types/enums.generated';

export type RoleOption = {
    value: RoleName;
    label: string;
};

export type AdminUser = {
    id: number;
    name: string;
    email: string;
    role: RoleName;
    roleLabel: string;
    teamIds: number[];
    isActive: boolean;
};

export type AdminTeamMember = {
    id: number;
    name: string;
    roleLabel: string;
};

export type AdminTeam = {
    id: number;
    name: string;
    description: string | null;
    members: AdminTeamMember[];
};

export type AdminTab = 'users' | 'teams';

export type TeamOption = {
    id: number;
    name: string;
};

// Un bot Telegram vu par l'écran d'administration. Ni token ni secret (INV-4) ;
// les dates sont en ISO 8601 UTC.
export type AdminBot = {
    id: number;
    name: string;
    username: string | null;
    telegramBotId: number;
    defaultTeamId: number;
    status: BotStatus;
    webhookLastErrorAt: string | null;
    statusCheckedAt: string | null;
    tokenRegisteredAt: string | null;
};
