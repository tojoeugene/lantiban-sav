export type ContextCustomerState = 'linked' | 'link' | 'none';

/**
 * Bloc « Client » du panneau de contexte (Q54 §6) : les fiches liées s'il y en
 * a ; sinon « Lier à un client » pour qui peut lier ; sinon « Aucun client lié. ».
 */
export function contextCustomerState(
    customers: readonly unknown[],
    canLink: boolean,
): ContextCustomerState {
    if (customers.length > 0) {
        return 'linked';
    }

    return canLink ? 'link' : 'none';
}
