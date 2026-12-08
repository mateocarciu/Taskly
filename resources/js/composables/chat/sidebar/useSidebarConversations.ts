import { useUserChatSocket } from '@/composables/chat/useChatSocket';
import type {
    ChatConversation,
    ConversationActivityPayload,
    SidebarConversationSource,
    TeamChannelGroup,
} from '@/types/chat';
import { router } from '@inertiajs/vue3';
import { ref, watch, type Ref } from 'vue';

const cloneConversation = (
    conversation: ChatConversation,
): ChatConversation => ({
    ...conversation,
});

const moveToTop = (list: ChatConversation[], conversationId: number) => {
    const index = list.findIndex((c) => c.id === conversationId);
    if (index > 0) {
        const [conversation] = list.splice(index, 1);
        list.unshift(conversation);
    }
};

/**
 * Local, mutable copies of the sidebar lists: re-synced whenever the page props
 * change and patched in place by realtime conversation activity.
 */
export function useSidebarConversations(
    source: SidebarConversationSource,
    currentUserId: Ref<number | undefined>,
) {
    const direct = ref<ChatConversation[]>([]);
    const groups = ref<ChatConversation[]>([]);
    const channelGroups = ref<TeamChannelGroup[]>([]);

    const findConversation = (
        conversationId: number,
    ): ChatConversation | undefined =>
        direct.value.find((c) => c.id === conversationId) ??
        groups.value.find((c) => c.id === conversationId) ??
        channelGroups.value
            .flatMap((group) => group.channels)
            .find((c) => c.id === conversationId);

    const markLocallyRead = (conversationId: number) => {
        const conversation = findConversation(conversationId);
        if (conversation) conversation.unread_count = 0;
    };

    // The open conversation is being read, so it never shows as unread.
    const resetActiveUnread = () => {
        if (source.activeConversationId !== null) {
            markLocallyRead(source.activeConversationId);
        }
    };

    watch(
        () => [source.direct, source.groups, source.channelGroups] as const,
        ([nextDirect, nextGroups, nextChannelGroups]) => {
            direct.value = nextDirect.map(cloneConversation);
            groups.value = nextGroups.map(cloneConversation);
            channelGroups.value = nextChannelGroups.map((group) => ({
                team: { ...group.team },
                channels: group.channels.map(cloneConversation),
            }));
            resetActiveUnread();
        },
        { immediate: true },
    );

    watch(() => source.activeConversationId, resetActiveUnread);

    // The open conversation never contributes to a badge.
    const unreadTotal = (conversations: ChatConversation[]): number =>
        conversations.reduce(
            (total, conversation) =>
                conversation.id === source.activeConversationId
                    ? total
                    : total + (conversation.unread_count ?? 0),
            0,
        );

    /**
     * Apply a conversation activity to the sidebar.
     *
     * New messages (`created`) update the preview, bump the unread badge (never for
     * the open conversation or for the current user's own messages, which may arrive
     * from another tab) and move DMs/groups to the top. Edits and deletions only
     * refresh the preview when it shows that very message, leaving unread counts and
     * ordering untouched.
     */
    const applyActivity = (payload: ConversationActivityPayload): void => {
        const kind = payload.kind ?? 'created';
        const conversation = findConversation(payload.conversation_id);

        if (kind !== 'created') {
            if (
                conversation?.latest_message?.id === payload.latest_message.id
            ) {
                conversation.latest_message = payload.latest_message;
            }

            return;
        }

        if (!conversation) {
            router.reload({ only: ['direct', 'groups', 'channelGroups'] });

            return;
        }

        const isActive = conversation.id === source.activeConversationId;
        const isOwnMessage = payload.sender_id === currentUserId.value;
        const previous = conversation.latest_message;

        // The same message can be applied twice (local send + socket echo) or
        // arrive out of order; only ever move the preview forward.
        if (previous && previous.id >= payload.latest_message.id) {
            if (previous.id === payload.latest_message.id) {
                conversation.latest_message = payload.latest_message;
            }

            return;
        }

        conversation.latest_message = payload.latest_message;

        if (isActive) {
            conversation.unread_count = 0;
        } else if (!isOwnMessage) {
            conversation.unread_count = (conversation.unread_count ?? 0) + 1;
        }

        if (conversation.type === 'direct') {
            moveToTop(direct.value, conversation.id);
        } else if (conversation.type === 'group') {
            moveToTop(groups.value, conversation.id);
        }
    };

    useUserChatSocket(currentUserId, applyActivity);

    return {
        direct,
        groups,
        channelGroups,
        markLocallyRead,
        unreadTotal,
        applyActivity,
    };
}
