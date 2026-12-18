export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

// Mot de passe généré, affiché une seule fois (INV-4, E01-REQ-18). Il arrive
// dans le flash Inertia de la requête suivante et n'est jamais conservé.
export type GeneratedPassword = {
    userName: string;
    password: string;
};

export type FlashData = {
    toast?: FlashToast;
    status?: string;
    generatedPassword?: GeneratedPassword;
};
