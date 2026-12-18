import type { Permission } from '@/types/enums.generated';

// Champs partagés par HandleInertiaRequests, jamais le modèle entier.
export type User = {
    id: number;
    name: string;
    email: string;
};

// `permissions` : valeurs de Permission du compte, envoyées par le serveur
// (INV-1, E01-REQ-21). Le frontend filtre l'affichage, le serveur protège.
export type Auth = {
    user: User | null;
    permissions: Permission[];
};
