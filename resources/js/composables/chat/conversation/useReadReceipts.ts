import type {
    ChatConversation,
    ChatMessage,
    ConversationReadPayload,
    OwnDelivery,
    ReaderMarker,
    TimelineReceipts,
} from '@/types/chat';
import type { UserLabel } from '@/types/users';
import { computed, ref, toValue, watch, type MaybeRefOrGetter } from 'vue';

/**
 * How far the other participants have read the open conversation. Seeded from the
 * page's read_markers, then kept live from read events and new messages: sending a
 * message reads the conversation up to it without a read event. Markers only move
 * forward, so a stale snapshot or a late event never moves a receipt back.
 */
export function useReadReceipts(
    conversation: MaybeRefOrGetter<ChatConversation>,
    messages: MaybeRefOrGetter<ChatMessage[]>,
    currentUserId: MaybeRefOrGetter<number | undefined>,
) {
    const markers = ref(new Map<number, ReaderMarker>());

    // The server only sends read_markers where read receipts are on.
    const isEnabled = computed(
        () => toValue(conversation).read_markers !== undefined,
    );

    watch(
        [
            () => toValue(conversation).id,
            () => toValue(conversation).read_markers,
        ],
        ([id, list], previous) => {
            const known =
                previous?.[0] === id
                    ? markers.value
                    : new Map<number, ReaderMarker>();
            const next = new Map<number, ReaderMarker>();

            // Live events may be ahead of the snapshot; departed users are dropped.
            list?.forEach(({ user_id, name, last_read_message_id }) => {
                next.set(user_id, {
                    name,
                    marker: Math.max(
                        known.get(user_id)?.marker ?? 0,
                        last_read_message_id,
                    ),
                });
            });

            markers.value = next;
        },
        { immediate: true },
    );

    const advance = (userId: number, name: string, marker: number) => {
        if (userId === toValue(currentUserId)) return;

        const current = markers.value.get(userId);
        if (current && current.marker >= marker) return;

        markers.value.set(userId, { name, marker });
    };

    const isCurrentConversation = (conversationId: number): boolean =>
        isEnabled.value && conversationId === toValue(conversation).id;

    const applyRead = (payload: ConversationReadPayload) => {
        if (!isCurrentConversation(payload.conversation_id)) return;

        advance(
            payload.user_id,
            payload.user_name,
            payload.last_read_message_id,
        );
    };

    const applyMessage = (message: ChatMessage) => {
        if (!isCurrentConversation(message.conversation_id)) return;
        // System messages are posted without reading the conversation.
        if (message.type === 'system' || !message.user) return;

        advance(message.user.id, message.user.name, message.id);
    };

    /** Messages a receipt can show under: never a system announcement. */
    const anchorable = computed(() =>
        toValue(messages).filter((message) => message.type !== 'system'),
    );

    /**
     * Each reader under the newest loaded message they read. Ids are compared, so a
     * marker on a message not loaded yet (the read event is sent before the queued
     * message) lands on the previous one, and deleted placeholders count.
     */
    const anchors = computed(() => {
        const result = new Map<number, UserLabel[]>();

        markers.value.forEach(({ name, marker }, userId) => {
            const anchor = anchorable.value.findLast(
                (message) => message.id <= marker,
            );

            // Read before the loaded page, or up to their own message: nothing new.
            if (!anchor || anchor.user?.id === userId) return;

            result.set(anchor.id, [
                ...(result.get(anchor.id) ?? []),
                { id: userId, name },
            ]);
        });

        return result;
    });

    /**
     * Whether the peer of a direct conversation saw the current user's newest message.
     * Like the sidebar row, nothing is shown once the peer's account is deleted: they
     * will never read it.
     */
    const delivery = computed<OwnDelivery | null>(() => {
        const userId = toValue(currentUserId);
        const { type, participant_preview } = toValue(conversation);

        if (!isEnabled.value || type !== 'direct') return null;
        if (userId === undefined) return null;
        if (!participant_preview.some(({ id }) => id !== userId)) return null;

        const own = anchorable.value.findLast(
            (message) => message.user?.id === userId,
        );
        if (!own || own.deleted_at) return null;

        const [peer] = markers.value.values();

        return {
            messageId: own.id,
            state: (peer?.marker ?? 0) >= own.id ? 'seen' : 'sent',
        };
    });

    const receipts = computed<TimelineReceipts>(() => ({
        anchors: anchors.value,
        delivery: delivery.value,
    }));

    return { receipts, applyRead, applyMessage };
}
