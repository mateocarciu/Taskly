import { direct as directRoute } from '@/routes/conversations';
import type { ChatConversation, DirectMessagePage } from '@/types/chat';
import { useHttp } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { computed, onBeforeUnmount, ref, watch, type Ref } from 'vue';
import { toast } from 'vue-sonner';

const SEARCH_DEBOUNCE_MS = 250;

/**
 * Searches the user's direct messages and groups on the server, so it reaches the
 * pages the sidebar has not loaded and every participant, not only the preview.
 * `results` is null until the current query has settled.
 */
export function useDirectMessageSearch(query: Ref<string>) {
    const http = useHttp<Record<string, never>, DirectMessagePage>({});

    const term = computed(() => query.value.trim());
    const results = ref<ChatConversation[] | null>(null);
    const hasMore = ref(false);
    const isLoadingMore = ref(false);

    let nextCursor: string | null = null;
    /** Only the latest request may write results (see useUserSearch). */
    let latestRequest = 0;

    const fetchPage = async (search: string, cursor: string | null) => {
        const request = ++latestRequest;
        isLoadingMore.value = cursor !== null;

        try {
            const page = await http.get(
                directRoute.url({ query: { search, cursor } }),
            );
            if (request !== latestRequest) return;

            results.value = cursor
                ? [...(results.value ?? []), ...page.data]
                : page.data;
            hasMore.value = page.pagination.has_more;
            nextCursor = page.pagination.next_cursor;
        } catch {
            if (request !== latestRequest) return;

            toast.error('Unable to search your conversations.');
            results.value ??= [];
            hasMore.value = false;
        } finally {
            if (request === latestRequest) isLoadingMore.value = false;
        }
    };

    watch(term, () => {
        latestRequest++;
        results.value = null;
        hasMore.value = false;
        isLoadingMore.value = false;
        nextCursor = null;
    });

    watchDebounced(
        term,
        (search) => {
            if (search) void fetchPage(search, null);
        },
        { debounce: SEARCH_DEBOUNCE_MS },
    );

    const loadMore = async () => {
        if (hasMore.value && !isLoadingMore.value && results.value) {
            await fetchPage(term.value, nextCursor);
        }
    };

    onBeforeUnmount(() => {
        latestRequest++;
    });

    return { results, hasMore, isLoadingMore, loadMore };
}
