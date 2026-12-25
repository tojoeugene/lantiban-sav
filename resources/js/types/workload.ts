import type { RoleName } from '@/types/enums.generated';
import type { NamedRef } from '@/types/conversations';
import type { TicketListRow } from '@/types/tickets';

// Formes des props `teams`, `team`, `members` et `unassigned` de
// WorkloadController (F17, Q69, Q79).

export type WorkloadCell = {
    count: number;
    // Liste dont le total est `count`, construite par le serveur.
    url: string;
};

export type WorkloadCounts = {
    // Nul pour qui ne peut pas répondre : « — ».
    conversations: WorkloadCell | null;
    new: WorkloadCell;
    open: WorkloadCell;
    pending: WorkloadCell;
    // Priorité haute ou urgente.
    pressing: WorkloadCell;
    overdue: WorkloadCell;
    total: WorkloadCell;
};

export type WorkloadMember = NamedRef & {
    role: RoleName;
    // Nul pour un membre actif.
    state: 'disabled' | 'former' | null;
    counts: WorkloadCounts;
};

export type WorkloadUnassigned = {
    total: number;
    // « Tout voir ».
    url: string;
    rows: TicketListRow[];
    canAssign: boolean;
};
