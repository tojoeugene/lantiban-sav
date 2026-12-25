// Navigation clavier d'une liste d'onglets (WAI-ARIA) : flèches gauche et
// droite en boucle, Début et Fin. Une autre touche ne déplace rien (null).
export function nextTab<T>(tabs: T[], current: T, key: string): T | null {
    const index = tabs.indexOf(current);

    if (index === -1) {
        return null;
    }

    switch (key) {
        case 'ArrowRight':
            return tabs[(index + 1) % tabs.length];
        case 'ArrowLeft':
            return tabs[(index - 1 + tabs.length) % tabs.length];
        case 'Home':
            return tabs[0];
        case 'End':
            return tabs[tabs.length - 1];
        default:
            return null;
    }
}
