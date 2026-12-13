import type { ChatConversation, TeamChannelGroup } from '@/types/chat';
import { computed, ref, type Ref } from 'vue';

/** Client-side filtering of the sidebar lists by a free-text query. */
export function useSidebarSearch(
    lists: {
        directMessages: Ref<ChatConversation[]>;
        channelGroups: Ref<TeamChannelGroup[]>;
    },
    currentUserId: Ref<number | undefined>,
) {
    const query = ref('');
    const normalizedQuery = computed(() => query.value.trim().toLowerCase());
    const isSearching = computed(() => normalizedQuery.value.length > 0);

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

    const filteredDirectMessages = computed(() =>
        lists.directMessages.value.filter((conversation) =>
            matches(searchableName(conversation)),
        ),
    );

    const hasNoResults = computed(
        () =>
            isSearching.value &&
            filteredChannelGroups.value.length === 0 &&
            filteredDirectMessages.value.length === 0,
    );

    return {
        query,
        isSearching,
        filteredChannelGroups,
        filteredDirectMessages,
        hasNoResults,
    };
}
