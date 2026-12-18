import { index as usersIndex } from '@/routes/users';
import type { UserPage, UserSearchFilters, UserSummary } from '@/types/users';
import { useHttp } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { computed, onBeforeUnmount, onMounted, ref, toValue, watch } from 'vue';
import { toast } from 'vue-sonner';

const SEARCH_DEBOUNCE_MS = 250;

/**
 * Server-side search through users, loaded one page at a time (GET /users) and
 * narrowed by the given filters. The first page loads on mount.
 */
export function useUserSearch(filters: UserSearchFilters = {}) {
    const http = useHttp<Record<string, never>, UserPage>({});

    const query = ref('');
    const users = ref<UserSummary[]>([]);
    const hasMore = ref(false);
    const isLoading = ref(false);
    const isLoadingMore = ref(false);
    const hasFailed = ref(false);
    /** The search the list shows results for; null until the first page settles. */
    const loadedSearch = ref<string | null>(null);

    /**
     * True from the first keystroke, not only once the debounced request starts, so
     * the previous search's empty state never shows under the new query.
     */
    const isSearchPending = computed(
        () =>
            query.value.trim() !== loadedSearch.value ||
            (isLoading.value && !isLoadingMore.value),
    );

    let nextCursor: string | null = null;
    /**
     * Only the latest request may write results. Older ones are left to finish rather
     * than cancelled: useHttp's cancel token aborts the instance's current request,
     * which may already be a newer one.
     */
    let latestRequest = 0;

    const fetchPage = async (search: string, cursor: string | null) => {
        const request = ++latestRequest;
        isLoading.value = true;
        isLoadingMore.value = cursor !== null;

        try {
            const page = await http.get(
                usersIndex.url({
                    query: {
                        search: search || null,
                        cursor,
                        team_id: toValue(filters.teamId) ?? null,
                        outside_team_id: toValue(filters.outsideTeamId) ?? null,
                        conversation_id:
                            toValue(filters.conversationId) ?? null,
                        exclude_self: toValue(filters.excludeSelf) ? 1 : null,
                    },
                }),
            );
            if (request !== latestRequest) return;

            users.value = cursor ? [...users.value, ...page.data] : page.data;
            hasMore.value = page.pagination.has_more;
            nextCursor = page.pagination.next_cursor;
            hasFailed.value = false;
        } catch {
            if (request !== latestRequest) return;

            toast.error('Unable to load users.');
            // A failed "Load more" keeps the list; a failed search has nothing to show.
            if (cursor === null) {
                users.value = [];
                hasMore.value = false;
                hasFailed.value = true;
            }
        } finally {
            if (request === latestRequest) {
                loadedSearch.value = search;
                isLoading.value = false;
                isLoadingMore.value = false;
            }
        }
    };

    const refresh = () => fetchPage(query.value.trim(), null);

    const loadMore = async () => {
        if (hasMore.value && !isLoading.value && loadedSearch.value !== null) {
            await fetchPage(loadedSearch.value, nextCursor);
        }
    };

    watchDebounced(query, refresh, { debounce: SEARCH_DEBOUNCE_MS });
    watch(
        () => [
            toValue(filters.teamId),
            toValue(filters.outsideTeamId),
            toValue(filters.conversationId),
            toValue(filters.excludeSelf),
        ],
        refresh,
    );

    onMounted(refresh);

    onBeforeUnmount(() => {
        latestRequest++;
    });

    return {
        query,
        users,
        hasMore,
        isLoadingMore,
        isSearchPending,
        hasFailed,
        loadedSearch,
        refresh,
        loadMore,
    };
}
