import type { ChatConversation, TeamChannelGroup } from '@/types/chat';
import { computed, ref, type Ref } from 'vue';

/** Client-side filtering of the sidebar lists by a free-text query. */
export function useSidebarSearch(
    lists: {
        direct: Ref<ChatConversation[]>;
        groups: Ref<ChatConversation[]>;
        channelGroups: Ref<TeamChannelGroup[]>;
    },
    currentUserId: Ref<number | undefined>,
) {
    const query = ref('');
    const normalizedQuery = computed(() => query.value.trim().toLowerCase());
    const isSearching = computed(() => normalizedQuery.value.length > 0);

    const directName = (conversation: ChatConversation): string =>
        conversation.participants.find(
            (participant) => participant.id !== currentUserId.value,
        )?.name ??
        conversation.name ??
        '';

    const groupName = (conversation: ChatConversation): string =>
        conversation.name ??
        conversation.participants
            .map((participant) => participant.name)
            .join(' ');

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

    const filteredDirect = computed(() =>
        lists.direct.value.filter((conversation) =>
            matches(directName(conversation)),
        ),
    );

    const filteredGroups = computed(() =>
        lists.groups.value.filter((conversation) =>
            matches(groupName(conversation)),
        ),
    );

    const hasNoResults = computed(
        () =>
            isSearching.value &&
            filteredChannelGroups.value.length === 0 &&
            filteredDirect.value.length === 0 &&
            filteredGroups.value.length === 0,
    );

    return {
        query,
        isSearching,
        filteredChannelGroups,
        filteredDirect,
        filteredGroups,
        hasNoResults,
    };
}
