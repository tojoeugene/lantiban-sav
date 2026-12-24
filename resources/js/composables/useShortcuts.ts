import { onBeforeUnmount, onMounted } from 'vue';
import { DIALOG_SELECTOR, shortcutKey } from '@/lib/shortcuts';

/**
 * Écoute les raccourcis d'une page : `handler` ne reçoit que les touches qui
 * peuvent agir (hors champ, menu et dialogue ouvert).
 */
export function useShortcuts(
    handler: (key: string, event: KeyboardEvent) => void,
): void {
    function onKeydown(event: KeyboardEvent): void {
        const dialogOpen = document.querySelector(DIALOG_SELECTOR) !== null;
        const key = shortcutKey(event, dialogOpen);

        if (key !== null) {
            handler(key, event);
        }
    }

    onMounted(() => window.addEventListener('keydown', onKeydown));
    onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
}
