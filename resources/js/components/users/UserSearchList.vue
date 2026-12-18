<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import UserOption from '@/components/users/UserOption.vue';
import { useUserSearch } from '@/composables/useUserSearch';
import type { UserSummary } from '@/types/users';
import { Search, UserX } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        selectedIds: number[];
        indicator?: 'checkbox' | 'radio' | 'check';
        searchPlaceholder?: string;
        emptyMessage?: string;
        listLabel?: string;
        teamId?: number | null;
        outsideTeamId?: number | null;
        conversationId?: number | null;
        excludeSelf?: boolean;
    }>(),
    {
        indicator: 'check',
        searchPlaceholder: 'Search by name or email',
        emptyMessage: 'There is nobody else here yet.',
        listLabel: 'People',
        teamId: null,
        outsideTeamId: null,
        conversationId: null,
        excludeSelf: false,
    },
);

const emit = defineEmits<{
    select: [user: UserSummary];
    activate: [user: UserSummary];
}>();

defineSlots<{
    /** Fixed choices listed above the people, such as "Unassigned". */
    options?: (props: { isSearching: boolean }) => unknown;
}>();

const {
    query,
    users,
    hasMore,
    isLoadingMore,
    isSearchPending,
    hasFailed,
    loadedSearch,
    refresh,
    loadMore,
} = useUserSearch({
    teamId: () => props.teamId,
    outsideTeamId: () => props.outsideTeamId,
    conversationId: () => props.conversationId,
    excludeSelf: () => props.excludeSelf,
});

const isSearching = computed(() => query.value.trim() !== '');

const searchInput = ref<HTMLInputElement | null>(null);
const listbox = ref<HTMLElement | null>(null);

const options = (): HTMLElement[] =>
    Array.from(
        listbox.value?.querySelectorAll<HTMLElement>('[role="option"]') ?? [],
    );

/** Arrow keys move between options; ArrowDown from the search box enters the list. */
const moveFocus = (event: KeyboardEvent) => {
    const all = options();
    if (all.length === 0) return;

    const current = all.indexOf(document.activeElement as HTMLElement);

    if (event.key === 'ArrowUp' && current <= 0) {
        event.preventDefault();
        searchInput.value?.focus();

        return;
    }

    const targets: Record<string, number> = {
        ArrowDown: current + 1,
        ArrowUp: current - 1,
        Home: 0,
        End: all.length - 1,
    };
    const target = targets[event.key];
    if (target === undefined) return;

    event.preventDefault();
    all[Math.min(Math.max(target, 0), all.length - 1)]?.focus();
};

/**
 * The Load more button is disabled while loading, which drops its focus, so focus
 * moves to the first newly loaded person instead.
 */
const loadMoreAndFocus = async () => {
    const loadedCount = options().length;

    await loadMore();
    await nextTick();

    const all = options();
    all[Math.min(loadedCount, all.length - 1)]?.focus();
};

const enterList = (event: KeyboardEvent) => {
    if (event.key !== 'ArrowDown') return;

    event.preventDefault();
    options()[0]?.focus();
};
</script>

<template>
    <div>
        <div class="relative border-b border-border">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <input
                ref="searchInput"
                v-model="query"
                type="search"
                :placeholder="searchPlaceholder"
                :aria-label="searchPlaceholder"
                class="h-10 w-full bg-transparent pr-3 pl-9 text-sm outline-none placeholder:text-muted-foreground [&::-webkit-search-cancel-button]:hidden"
                @keydown="enterList"
            />
        </div>

        <div class="max-h-60 overflow-y-auto p-1">
            <div
                ref="listbox"
                role="listbox"
                :aria-multiselectable="indicator === 'checkbox'"
                :aria-label="listLabel"
                :aria-busy="isSearchPending"
                @keydown="moveFocus"
            >
                <slot name="options" :is-searching="isSearching" />

                <UserOption
                    v-for="user in users"
                    :key="user.id"
                    :name="user.name"
                    :description="user.email"
                    :selected="selectedIds.includes(user.id)"
                    :indicator="indicator"
                    @click="emit('select', user)"
                    @dblclick="emit('activate', user)"
                />
            </div>

            <div
                v-if="isSearchPending"
                class="flex justify-center py-8 text-muted-foreground"
            >
                <Spinner />
            </div>

            <div v-else-if="hasMore" class="p-1">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="w-full text-muted-foreground"
                    :disabled="isLoadingMore"
                    @click="loadMoreAndFocus"
                >
                    <Spinner v-if="isLoadingMore" />
                    Load more
                </Button>
            </div>

            <div
                v-else-if="hasFailed"
                class="flex flex-col items-center gap-2 px-4 py-8 text-center"
                role="alert"
            >
                <p class="text-sm text-muted-foreground">
                    People couldn't be loaded.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="refresh"
                >
                    Try again
                </Button>
            </div>

            <div
                v-else-if="users.length === 0"
                class="flex flex-col items-center gap-2 px-4 py-8 text-center"
                role="status"
            >
                <UserX class="size-6 text-muted-foreground/60" />
                <p class="text-sm text-muted-foreground">
                    {{
                        loadedSearch
                            ? 'No one matches your search.'
                            : emptyMessage
                    }}
                </p>
            </div>
        </div>
    </div>
</template>
