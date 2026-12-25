/**
 * Réponses prédéfinies (F16, Q67, Q77) : filtre du menu, insertion dans le
 * brouillon et textes. Fonctions pures, sans DOM. Rien ici n'envoie quoi que ce
 * soit.
 */
import { fold } from '@/lib/mentions';
import type { CannedResponse } from '@/types/cannedResponses';

export const CANNED_COPY = {
    button: 'Réponses prédéfinies',
    filter: 'Filtrer les réponses',
    empty: 'Aucune réponse prédéfinie.',
    loading: 'Chargement…',
    inserted: 'Réponse insérée : relisez puis envoyez.',
};

/** Sur le titre et le texte, sans tenir compte de la casse ni des accents. */
export function filterCannedResponses(
    responses: readonly CannedResponse[],
    query: string,
): CannedResponse[] {
    const wanted = fold(query);

    return responses.filter((response) =>
        [response.title, response.content].some((value) =>
            fold(value).includes(wanted),
        ),
    );
}

/**
 * Insère `inserted` à `position` (unités UTF-16), tel quel : ni espace ni retour
 * à la ligne ajouté, rien d'effacé (Q77). `caret` suit le texte inséré.
 */
export function insertAt(
    text: string,
    position: number,
    inserted: string,
): { text: string; caret: number } {
    return {
        text: text.slice(0, position) + inserted + text.slice(position),
        caret: position + inserted.length,
    };
}

export function deleteCannedResponseText(title: string): string {
    return `La réponse « ${title} » ne sera plus proposée. Les messages déjà envoyés ne changent pas.`;
}
