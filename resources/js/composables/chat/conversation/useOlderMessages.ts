import { index as messagesIndex } from '@/routes/conversations/messages';
import type { MessagePage, UseOlderMessagesOptions } from '@/types/chat';
import { useHttp } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import { toast } from 'vue-sonner';

/** After a failed load, automatic (scroll/fill) loads pause for this long. */
const LOAD_RETRY_COOLDOWN_MS = 5000;

/**
 * Cursor pagination towards older messages. A load is owned by the conversation it
 * was started for: switching conversation (or resetting) cancels it, and late
 * responses of abandoned loads are ignored silently.
 */
export function useOlderMessages(options: UseOlderMessagesOptions) {
    const { conversationId, messages, hasMore } = options;

    const http = useHttp<Record<string, never>, MessagePage>({});
    const isLoadingOlder = ref(false);

    /** The page load owned by the current conversation (shared by concurrent callers). */
    let pendingLoad: Promise<boolean> | null = null;
    /** Cancels the in-flight older-page request of the current owner. */
    let cancelRequest: (() => void) | null = null;
    /**
     * Settles once the last issued older-page request finished. useHttp tracks a single
     * request per instance, so a new request waits for an abandoned (cancelled) one.
     */
    let requestSettled: Promise<void> | null = null;
    let lastFailureAt = 0;

    const isLoaded = (messageId: number): boolean =>
        messages.value.some((message) => message.id === messageId);

    /** Abandon the in-flight load, if any. */
    const cancel = () => {
        cancelRequest?.();
        cancelRequest = null;
        pendingLoad = null;
        isLoadingOlder.value = false;
    };

    /** Abandon the in-flight load and forget the retry cooldown. */
    const reset = () => {
        cancel();
        lastFailureAt = 0;
    };

    const fetchPage = async (
        beforeId: number,
        requestedFor: number,
        isCurrent: () => boolean,
    ): Promise<boolean> => {
        try {
            if (requestSettled) await requestSettled;
            if (!isCurrent()) return false;

            const request = http.get(
                messagesIndex.url(requestedFor, {
                    query: { before: beforeId },
                }),
                {
                    onCancelToken: (token) => {
                        cancelRequest = token.cancel;
                    },
                },
            );

            const settled = request.then(
                () => undefined,
                () => undefined,
            );
            requestSettled = settled;
            void settled.then(() => {
                if (requestSettled === settled) requestSettled = null;
            });

            const response = await request;
            if (!isCurrent()) return false;

            const knownIds = new Set(messages.value.map((m) => m.id));
            const older = response.data.filter((m) => !knownIds.has(m.id));

            hasMore.value = response.pagination.has_more && older.length > 0;
            if (older.length === 0) return false;

            await options.prepend(older);

            return true;
        } catch {
            // Cancelled requests belong to an abandoned load: stay silent.
            if (isCurrent()) {
                lastFailureAt = Date.now();
                toast.error('Unable to load earlier messages.');
            }

            return false;
        } finally {
            if (isCurrent()) {
                pendingLoad = null;
                cancelRequest = null;
                isLoadingOlder.value = false;
            }
        }
    };

    /**
     * Load the previous page of messages. Concurrent callers share the same request.
     * Resolves to true when new messages were prepended.
     */
    const loadOlder = (): Promise<boolean> => {
        if (pendingLoad) return pendingLoad;

        const oldest = messages.value[0];
        if (!hasMore.value || !oldest) return Promise.resolve(false);

        const requestedFor = conversationId.value;

        // Deferred by a microtask so `load` is assigned before the ownership check runs.
        const load: Promise<boolean> = Promise.resolve().then(() =>
            fetchPage(oldest.id, requestedFor, () => pendingLoad === load),
        );

        pendingLoad = load;
        isLoadingOlder.value = true;

        return load;
    };

    /** Whether an automatic load may start (idle, more history, no recent failure). */
    const canAutoLoad = (): boolean =>
        hasMore.value &&
        !pendingLoad &&
        Date.now() - lastFailureAt > LOAD_RETRY_COOLDOWN_MS;

    /** Keep loading older pages while `needsMore` holds (or until history ends). */
    const fillViewport = async (needsMore: () => boolean) => {
        const requestedFor = conversationId.value;

        while (
            needsMore() &&
            requestedFor === conversationId.value &&
            canAutoLoad()
        ) {
            if (!(await loadOlder())) break;
        }
    };

    /**
     * Load older pages until the given message is loaded or history ends.
     * Resolves to false when the conversation changed in the meantime.
     */
    const loadBackTo = async (messageId: number): Promise<boolean> => {
        const requestedFor = conversationId.value;

        while (
            !isLoaded(messageId) &&
            hasMore.value &&
            (messages.value[0]?.id ?? 0) > messageId
        ) {
            const loaded = await loadOlder();
            if (!loaded || requestedFor !== conversationId.value) break;
        }

        return requestedFor === conversationId.value;
    };

    onBeforeUnmount(cancel);

    return {
        isLoadingOlder,
        loadOlder,
        canAutoLoad,
        fillViewport,
        loadBackTo,
        cancel,
        reset,
    };
}
