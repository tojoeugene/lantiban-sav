import { ref, watch } from 'vue';
import { takenTicketLeft } from '@/lib/dashboard';

/** Carte dont le titre reprend le focus. */
type FocusCard = {
    contains: (element: Element) => boolean;
    focusTitle: () => void;
};

/**
 * Après une affectation depuis une carte, la ligne et son action
 * disparaissent : le focus, resté sans élément, va au titre de la carte.
 * L'identifiant rendu est à remplir au moment du geste, car l'action démontée
 * n'annonce plus rien à la réponse.
 */
export function useFocusAfterRemoval(
    rows: () => readonly { id: number }[] | undefined,
    card: () => FocusCard | null,
) {
    const takenId = ref<number | null>(null);

    watch(
        rows,
        (next) => {
            if (!takenTicketLeft(takenId.value, next)) {
                return;
            }

            takenId.value = null;

            const focused = document.activeElement;

            // Un focus déplacé ailleurs entre-temps n'est pas repris.
            if (
                focused === null ||
                focused === document.body ||
                card()?.contains(focused)
            ) {
                card()?.focusTitle();
            }
        },
        { flush: 'post' },
    );

    return takenId;
}
