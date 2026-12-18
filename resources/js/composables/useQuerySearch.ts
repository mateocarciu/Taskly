import { router } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { ref } from 'vue';

const SEARCH_DEBOUNCE_MS = 300;

/**
 * A search box for a server-paginated page: the search lives in the URL, so it
 * survives a reload and the page links keep it. A new search starts from page one.
 */
export function useQuerySearch(url: string, initial: string, only: string[]) {
    const search = ref(initial);

    watchDebounced(
        search,
        (value) => {
            const term = value.trim();

            router.get(url, term === '' ? {} : { search: term }, {
                only,
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        },
        { debounce: SEARCH_DEBOUNCE_MS },
    );

    return { search };
}
