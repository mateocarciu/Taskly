import type { ChatMessage, ReactionGroup } from '@/types/chat';
import { ref } from 'vue';

/**
 * Local copy of a conversation's loaded messages, kept in chronological (ASC id)
 * order: oldest first, newest last. Every mutation replaces the array so watchers
 * and computed timelines see a new reference.
 */
export function useChatMessages(
    initial: ChatMessage[],
    initialHasMore: boolean,
) {
    const messages = ref<ChatMessage[]>([...initial]);
    /** Whether older pages exist before the oldest loaded message. */
    const hasMore = ref(initialHasMore);

    const findLoaded = (messageId: number): ChatMessage | undefined =>
        messages.value.find((message) => message.id === messageId);

    const isLoaded = (messageId: number): boolean =>
        messages.value.some((message) => message.id === messageId);

    /** Replace the whole list (conversation switch or fresh server data). */
    const reset = (list: ChatMessage[], more: boolean) => {
        messages.value = [...list];
        hasMore.value = more;
    };

    /** Prepend an older page (already de-duplicated by the caller). */
    const prepend = (older: ChatMessage[]) => {
        messages.value = [...older, ...messages.value];
    };

    /**
     * Insert a message at its chronological (id) position. Broadcasts can be delivered
     * after a later message (e.g. our own send), so appending blindly would misorder them.
     * Returns false for duplicates and for messages belonging to a page not loaded yet.
     */
    const insert = (message: ChatMessage): boolean => {
        if (isLoaded(message.id)) return false;

        const list = messages.value;
        let index = list.length;

        while (index > 0 && list[index - 1].id > message.id) index -= 1;

        if (index === 0 && list.length > 0 && hasMore.value) return false;

        messages.value = [
            ...list.slice(0, index),
            message,
            ...list.slice(index),
        ];

        return true;
    };

    /** Apply an edited message, refreshing the quoted body of its replies too. */
    const replace = (updated: ChatMessage) => {
        messages.value = messages.value.map((message) => {
            if (message.id === updated.id) return { ...message, ...updated };

            if (message.reply_to?.id === updated.id) {
                return {
                    ...message,
                    reply_to: { ...message.reply_to, body: updated.body },
                };
            }

            return message;
        });
    };

    /** Blank a deleted message and flag the replies quoting it as deleted. */
    const markDeleted = (messageId: number) => {
        const deletedAt = new Date().toISOString();

        messages.value = messages.value.map((message) => {
            if (message.id === messageId) {
                return {
                    ...message,
                    body: '',
                    deleted_at: message.deleted_at ?? deletedAt,
                    attachments: [],
                    reactions: [],
                };
            }

            if (message.reply_to?.id === messageId) {
                return {
                    ...message,
                    reply_to: {
                        ...message.reply_to,
                        body: null,
                        deleted: true,
                        has_attachments: false,
                    },
                };
            }

            return message;
        });
    };

    const updateReactions = (messageId: number, reactions: ReactionGroup[]) => {
        messages.value = messages.value.map((message) =>
            message.id === messageId ? { ...message, reactions } : message,
        );
    };

    /**
     * Merge a fresh latest page into the loaded messages instead of replacing them, so
     * older pages the user already scrolled through survive a catch-up. Loaded messages
     * inside the fresh page's id range are replaced by the server's versions (edits,
     * deletions, reactions); the rest are kept. Returns the messages newer than what
     * was loaded, or null when the fresh page does not overlap what is loaded (too much
     * was missed to stitch: the caller should reset instead).
     */
    const mergeLatestPage = (
        incoming: ChatMessage[],
        incomingHasMore: boolean,
    ): ChatMessage[] | null => {
        const local = messages.value;
        const incomingOldest = incoming[0];
        const incomingNewest = incoming[incoming.length - 1];
        const localOldest = local[0];
        const localNewest = local[local.length - 1];

        if (
            !incomingOldest ||
            !incomingNewest ||
            !localOldest ||
            !localNewest ||
            incomingOldest.id > localNewest.id
        ) {
            return null;
        }

        const knownIds = new Set(local.map((message) => message.id));
        const kept = local.filter(
            (message) =>
                message.id < incomingOldest.id ||
                message.id > incomingNewest.id,
        );
        const merged = [...kept, ...incoming].sort((a, b) => a.id - b.id);

        messages.value = merged;

        // Older pages loaded locally keep their own cursor state.
        if (localOldest.id >= incomingOldest.id) {
            hasMore.value = incomingHasMore;
        }

        return merged.filter(
            (message) =>
                message.id > localNewest.id && !knownIds.has(message.id),
        );
    };

    return {
        messages,
        hasMore,
        findLoaded,
        isLoaded,
        reset,
        prepend,
        insert,
        replace,
        markDeleted,
        updateReactions,
        mergeLatestPage,
    };
}
