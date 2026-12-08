import { getCurrentScope, onScopeDispose, readonly, ref, type Ref } from 'vue';

/**
 * Timestamp (ms) of the start of the current local day. Shared by every
 * consumer so a single timer keeps all "Today" labels in sync.
 */
const today = ref(startOfLocalDay());

let consumers = 0;
let midnightTimer: ReturnType<typeof setTimeout> | null = null;

function startOfLocalDay(now: Date = new Date()): number {
    const start = new Date(now);
    start.setHours(0, 0, 0, 0);

    return start.getTime();
}

function refresh(): void {
    const current = startOfLocalDay();

    if (current !== today.value) {
        today.value = current;
    }
}

function scheduleNextMidnight(): void {
    if (midnightTimer) {
        clearTimeout(midnightTimer);
    }

    const now = new Date();
    const nextMidnight = new Date(now);
    nextMidnight.setHours(24, 0, 0, 0);

    // A small buffer guards against timers firing a few ms early.
    midnightTimer = setTimeout(
        () => {
            refresh();
            scheduleNextMidnight();
        },
        nextMidnight.getTime() - now.getTime() + 1000,
    );
}

function handleVisibilityChange(): void {
    if (document.visibilityState !== 'visible') {
        return;
    }

    // Timers are throttled or frozen in background tabs (and across sleep),
    // so re-check the day and re-arm the timer when the tab comes back.
    refresh();
    scheduleNextMidnight();
}

function start(): void {
    refresh();
    scheduleNextMidnight();
    document.addEventListener('visibilitychange', handleVisibilityChange);
}

function stop(): void {
    if (midnightTimer) {
        clearTimeout(midnightTimer);
        midnightTimer = null;
    }

    document.removeEventListener('visibilitychange', handleVisibilityChange);
}

/**
 * Reactive start-of-today timestamp that updates right after local midnight
 * and whenever the tab becomes visible again. Read it inside a computed to
 * make "today"-relative formatting re-evaluate when the day changes.
 */
export function useToday(): Readonly<Ref<number>> {
    if (typeof window === 'undefined' || !getCurrentScope()) {
        return readonly(today);
    }

    if (consumers === 0) {
        start();
    }

    consumers++;

    onScopeDispose(() => {
        consumers--;

        if (consumers === 0) {
            stop();
        }
    });

    return readonly(today);
}
