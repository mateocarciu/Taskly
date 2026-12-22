import { InertiaLinkProps } from '@inertiajs/vue3';
import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function urlIsActive(
    urlToCheck: NonNullable<InertiaLinkProps['href']>,
    currentUrl: string,
    { nested = false }: { nested?: boolean } = {},
) {
    const cleanUrlToCheck = toUrl(urlToCheck).split(/[?#]/)[0];
    const cleanCurrentUrl = currentUrl.split(/[?#]/)[0];

    return (
        cleanUrlToCheck === cleanCurrentUrl ||
        (nested && cleanCurrentUrl.startsWith(`${cleanUrlToCheck}/`))
    );
}

export function toUrl(href: NonNullable<InertiaLinkProps['href']>) {
    return typeof href === 'string' ? href : href?.url;
}

export function capitalize(value: string) {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

export const MIN_LOADING_DURATION_MS = 500;

export function ensureMinimumDelay(
    startedAt: number,
    minimumMs = MIN_LOADING_DURATION_MS,
) {
    const remaining = Math.max(0, minimumMs - (Date.now() - startedAt));

    return remaining > 0
        ? new Promise<void>((resolve) => setTimeout(resolve, remaining))
        : Promise.resolve();
}

/**
 * Format a byte count for display (e.g. "1.5 MB").
 */
export function formatBytes(bytes: number, decimals = 1): string {
    if (bytes <= 0) return '0 B';

    const units = ['B', 'KB', 'MB', 'GB'];
    const index = Math.min(
        Math.floor(Math.log(bytes) / Math.log(1024)),
        units.length - 1,
    );

    return `${parseFloat((bytes / 1024 ** index).toFixed(Math.max(0, decimals)))} ${units[index]}`;
}
