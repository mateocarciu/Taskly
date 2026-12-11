import { router } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import { nextTick, onBeforeUnmount, onMounted } from 'vue';

/**
 * Whether the document itself was loaded through a back/forward navigation, in which
 * case Inertia renders the page from the (possibly stale) history snapshot.
 * Consumed by the first mounted instance.
 */
let documentRestoredFromHistory =
    typeof window !== 'undefined' &&
    window.performance
        ?.getEntriesByType('navigation')
        .some(
            (entry) =>
                (entry as PerformanceNavigationTiming).type === 'back_forward',
        ) === true;

/**
 * Refreshes the given page props whenever the rendered state may be stale: history
 * (back/forward) restores, bfcache restores and socket reconnects. Reloads triggered
 * by a reconnect are flagged so the page can merge them instead of swapping them in.
 */
export function useServerStateSync(component: string, only: string[]) {
    /** Set while a post-reconnect reload is in flight: its props are merged, not swapped in. */
    let mergeNextReload = false;

    const refresh = () => {
        router.reload({ only });
    };

    /** Events broadcast while the socket was down are lost: refetch and merge. */
    const catchUp = () => {
        mergeNextReload = true;

        router.reload({
            only,
            onFinish: () => {
                // The props watcher (if the reload changed anything) has run by then.
                void nextTick(() => {
                    mergeNextReload = false;
                });
            },
        });
    };

    /** Whether the props being applied come from a catch-up reload (clears the flag). */
    const takeMergeRequest = (): boolean => {
        const shouldMerge = mergeNextReload;
        mergeNextReload = false;

        return shouldMerge;
    };

    // Back/forward visits restore the page from the history snapshot without a request,
    // so messages, read state and the sidebar may be stale. Inertia fires `navigate`
    // without a visit id only for those popstate restores.
    const stopListeningToNavigation = router.on('navigate', (event) => {
        if (
            event.detail.visitId === undefined &&
            event.detail.page.component === component
        ) {
            refresh();
        }
    });

    // Pages restored from the browser back/forward cache keep their old JS state.
    useEventListener(window, 'pageshow', (event: PageTransitionEvent) => {
        if (event.persisted) refresh();
    });

    onMounted(() => {
        if (documentRestoredFromHistory) {
            documentRestoredFromHistory = false;
            refresh();
        }
    });

    onBeforeUnmount(stopListeningToNavigation);

    return { refresh, catchUp, takeMergeRequest };
}
