import type { InertiaLinkProps } from '@inertiajs/vue3';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

/** Coche ou décoche une valeur d'un menu à cases, dans l'ordre de l'énumération. */
export function toggleInOrder<T>(
    chosen: readonly T[],
    value: T,
    order: readonly T[],
): T[] {
    const next = chosen.includes(value)
        ? chosen.filter((one) => one !== value)
        : [...chosen, value];

    return order.filter((one) => next.includes(one));
}

/** Bouton d'un menu à cases : « Priorité », ou « Priorité (2) ». */
export function countedLabel(label: string, count: number): string {
    return count === 0 ? label : `${label} (${count})`;
}

export function toUrl(href: NonNullable<InertiaLinkProps['href']>) {
    return typeof href === 'string' ? href : href?.url;
}
