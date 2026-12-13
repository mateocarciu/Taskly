import type { PageWindowItem } from '@/types';

const MAX_FULL_PAGES = 7;

/**
 * The page buttons to show: the first and last page, the current one with its
 * neighbours, and gaps for the rest. Near either end, the first or last three
 * pages stay together (1 2 3 … 13, 1 … 5 6 7 … 13, 1 … 11 12 13). A gap never
 * hides a single page: that page is shown instead.
 */
export function pageWindow(current: number, last: number): PageWindowItem[] {
    if (last <= MAX_FULL_PAGES) {
        return Array.from({ length: last }, (_, index) => index + 1);
    }

    let start = Math.max(2, current - 1);
    let end = Math.min(last - 1, current + 1);

    if (current <= 3) {
        start = 2;
        end = Math.max(3, current + 1);
    }

    if (current >= last - 2) {
        start = Math.min(last - 2, current - 1);
        end = last - 1;
    }

    if (start === 3) start = 2;
    if (end === last - 2) end = last - 1;

    const middle = Array.from(
        { length: end - start + 1 },
        (_, index) => start + index,
    );

    return [
        1,
        ...(start > 2 ? (['gap-start'] as const) : []),
        ...middle,
        ...(end < last - 1 ? (['gap-end'] as const) : []),
        last,
    ];
}
