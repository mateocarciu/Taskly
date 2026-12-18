import { useDirectMessageSearch } from '@/composables/chat/sidebar/useDirectMessageSearch';
import { useSidebarStore } from '@/composables/chat/sidebar/useSidebarStore';
import type { ChatConversation, TeamChannelGroup } from '@/types/chat';
import { computed, ref, type Ref } from 'vue';

/**
 * Filters the sidebar by a free-text query. Channels are all loaded, so they are
 * filtered here; direct messages are searched on the server, and filtered among the
 * loaded ones until its answer arrives.
 */
export function useSidebarSearch(
    lists: {
        directMessages: Ref<ChatConversation[]>;
        channelGroups: Ref<TeamChannelGroup[]>;
    },
    currentUserId: Ref<number | undefined>,
) {
    const { findConversation } = useSidebarStore();

    const query = ref('');
    const normalizedQuery = computed(() => query.value.trim().toLowerCase());
    const isSearching = computed(() => normalizedQuery.value.length > 0);

    const search = useDirectMessageSearch(query);

    const searchableName = (conversation: ChatConversation): string => {
        if (conversation.type === 'direct') {
            return (
                conversation.participant_preview.find(
                    (participant) => participant.id !== currentUserId.value,
                )?.name ??
                conversation.name ??
                ''
            );
        }

        return (
            conversation.name ??
            conversation.participant_preview
                .map((participant) => participant.name)
                .join(' ')
        );
    };

    const matches = (value: string | null | undefined): boolean =>
        !isSearching.value ||
        (value ?? '').toLowerCase().includes(normalizedQuery.value);

    const filteredChannelGroups = computed(() =>
        lists.channelGroups.value
            .map((group) => ({
                team: group.team,
                channels: group.channels.filter((channel) =>
                    matches(channel.name),
                ),
            }))
            .filter((group) => !isSearching.value || group.channels.length > 0),
    );

    const filteredDirectMessages = computed(() => {
        if (!isSearching.value) return lists.directMessages.value;

        if (search.results.value) {
            return search.results.value.map(
                (result) => findConversation(result.id) ?? result,
            );
        }

        return lists.directMessages.value.filter((conversation) =>
            matches(searchableName(conversation)),
        );
    });

    const hasNoResults = computed(
        () =>
            isSearching.value &&
            search.results.value !== null &&
            filteredChannelGroups.value.length === 0 &&
            filteredDirectMessages.value.length === 0,
    );

    return {
        query,
        isSearching,
        filteredChannelGroups,
        filteredDirectMessages,
        hasNoResults,
        hasMoreResults: search.hasMore,
        isLoadingMoreResults: search.isLoadingMore,
        loadMoreResults: search.loadMore,
    };
}
