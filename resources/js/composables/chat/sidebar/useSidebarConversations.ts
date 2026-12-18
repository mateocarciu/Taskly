import { useUserChannel } from '@/composables/chat/realtime/useUserChannel';
import { useSidebarStore } from '@/composables/chat/sidebar/useSidebarStore';
import { index as chatIndex } from '@/routes/chat';
import type {
    ChatConversation,
    ConversationActivityPayload,
    ConversationReadPayload,
    ConversationRemovedPayload,
} from '@/types/chat';
import { router } from '@inertiajs/vue3';
import { computed, watch, type Ref } from 'vue';
import { toast } from 'vue-sonner';

/**
 * The sidebar lists (from the shared store), patched in place by realtime
 * conversation activity and reads.
 */
export function useSidebarConversations(
    activeConversationId: () => number | null,
    currentUserId: Ref<number | undefined>,
) {
    const store = useSidebarStore();
    const {
        directMessages,
        channelGroups,
        isLoaded,
        unloadedDirectUnread,
        findConversation,
    } = store;

    const markLocallyRead = (conversationId: number) => {
        const conversation = findConversation(conversationId);
        if (conversation) conversation.unread_count = 0;
    };

    // The open conversation is being read, so it never shows as unread, even after
    // the lists are reloaded.
    watch([directMessages, channelGroups], () => {
        const activeId = activeConversationId();
        if (activeId !== null) markLocallyRead(activeId);
    });

    // A conversation opened before its page was loaded (or just created) is fetched
    // on its own.
    watch(
        [activeConversationId, isLoaded],
        async ([activeId, loaded]) => {
            if (activeId === null || !loaded) return;

            await store.ensureConversation(activeId);
            markLocallyRead(activeId);
        },
        { immediate: true },
    );

    // The open conversation never contributes to a badge.
    const unreadTotal = (conversations: ChatConversation[]): number =>
        store.sectionUnread(
            conversations.filter(
                (conversation) => conversation.id !== activeConversationId(),
            ),
        );

    const directUnreadTotal = computed(
        () => unreadTotal(directMessages.value) + unloadedDirectUnread.value,
    );

    /**
     * Apply a conversation activity to the sidebar.
     *
     * New messages (`created`) update the preview, bump the unread badge (never for
     * the open conversation or for the current user's own messages, which may arrive
     * from another tab) and move direct messages, groups included, to the top.
     * Edits and deletions only refresh the preview when it shows that very
     * message, leaving unread counts and ordering untouched.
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

        // Not loaded yet: fetched with its server-side unread count.
        if (!conversation) {
            void store.ensureConversation(payload.conversation_id);

            return;
        }

        const isActive = conversation.id === activeConversationId();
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
        conversation.last_activity_at = payload.latest_message.created_at;

        // System messages announce member changes: the server never counts them as
        // unread, and the row's member preview and count must be re-read.
        const isSystem = payload.latest_message.type === 'system';
        // The read event is broadcast immediately while this one is queued, so
        // another tab may already have read the message announced here.
        const isAlreadyRead =
            payload.latest_message.id <=
            (conversation.last_read_message_id ?? 0);

        if (isActive) {
            conversation.unread_count = 0;
        } else if (!isOwnMessage && !isSystem && !isAlreadyRead) {
            conversation.unread_count = (conversation.unread_count ?? 0) + 1;
        }

        store.repositionDirect(conversation.id);

        if (isSystem) void store.refreshConversation(conversation.id);
    };

    /**
     * Apply the current user's read made in another tab or device. Reaching the latest
     * message clears the badge; an older marker leaves newer messages unread, which only
     * the server can count (own and system messages are not unread).
     */
    const applyOwnRead = ({
        conversation_id,
        last_read_message_id,
    }: ConversationReadPayload): void => {
        const conversation = findConversation(conversation_id);

        // Not loaded: its unread messages are part of the unloaded section total.
        if (!conversation) {
            void store.syncUnloadedDirectUnread();

            return;
        }

        conversation.last_read_message_id = Math.max(
            conversation.last_read_message_id ?? 0,
            last_read_message_id,
        );

        if (
            conversation.last_read_message_id >=
            (conversation.latest_message?.id ?? 0)
        ) {
            conversation.unread_count = 0;
        } else if ((conversation.unread_count ?? 0) > 0) {
            void store.refreshConversation(conversation_id);
        }
    };

    /**
     * The peer of a direct message read it, for its row's 'Seen'. A reload may already
     * include this read, and two reads sent close together can arrive out of order:
     * the marker only moves forward. Rows not loaded get it from the server.
     */
    const applyPeerRead = ({
        conversation_id,
        last_read_message_id,
    }: ConversationReadPayload): void => {
        const conversation = findConversation(conversation_id);
        if (conversation?.type !== 'direct') return;

        conversation.peer_last_read_message_id = Math.max(
            conversation.peer_last_read_message_id ?? 0,
            last_read_message_id,
        );
    };

    const applyRead = (payload: ConversationReadPayload): void => {
        if (payload.user_id === currentUserId.value) {
            applyOwnRead(payload);
        } else {
            applyPeerRead(payload);
        }
    };

    const handleRemoval = ({ conversation_id }: ConversationRemovedPayload) => {
        store.removeConversation(conversation_id);

        if (activeConversationId() !== conversation_id) return;

        router.visit(chatIndex(), {
            replace: true,
            onSuccess: () => {
                toast.info('You were removed from this conversation.');
            },
        });
    };

    useUserChannel(currentUserId, {
        'conversation.updated': applyActivity,
        'conversation.removed': handleRemoval,
        'conversation.read': applyRead,
    });

    return {
        directMessages,
        channelGroups,
        markLocallyRead,
        unreadTotal,
        directUnreadTotal,
        applyActivity,
    };
}
