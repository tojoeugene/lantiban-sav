import type { RoleName } from '@/types/enums.generated';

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
