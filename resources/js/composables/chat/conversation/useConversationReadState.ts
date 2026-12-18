import { socketHeaders } from '@/composables/chat/useChatSocket';
import { read } from '@/routes/conversations';
import { useHttp } from '@inertiajs/vue3';
import { useDocumentVisibility, useThrottleFn } from '@vueuse/core';
import { ref, watch, type Ref } from 'vue';

/** Minimum delay between two reads sent to the server. */
const READ_THROTTLE_MS = 2000;

/**
 * The current user's read marker and unseen messages in the open conversation. Reads
 * are throttled and deferred while the tab is hidden (or failed), then sent once the
 * tab is visible again with the view pinned to the latest messages.
 */
export function useConversationReadState(
    conversationId: Ref<number>,
    newestMessageId: () => number | null,
    isPinnedToBottom: Ref<boolean>,
) {
    const http = useHttp<{ message_id: number | null }>({ message_id: null });
    const visibility = useDocumentVisibility();
    /** Messages received while scrolled away from the bottom. */
    const unseenCount = ref(0);
    let hasPendingRead = false;

    // The trailing call replays the arguments of the latest call, so the ids are the
    // ones on screen when the read was requested: a message that arrived off-screen
    // in the meantime is never marked read, nor is another conversation's.
    const sendRead = useThrottleFn(
        async (conversation: number, messageId: number) => {
            if (visibility.value !== 'visible') {
                hasPendingRead = true;

                return;
            }

            hasPendingRead = false;
            http.message_id = messageId;

            try {
                await http.post(read.url(conversation), {
                    headers: socketHeaders(),
                });
            } catch {
                hasPendingRead = true;
            }
        },
        READ_THROTTLE_MS,
        true,
        true,
    );

    /** Mark the conversation read up to the newest message displayed right now. */
    const markAsRead = () => {
        const messageId = newestMessageId();

        if (messageId !== null) void sendRead(conversationId.value, messageId);
    };

    // A deferred read is recomputed when sent: the messages on screen may have changed.
    watch(visibility, (state) => {
        if (state === 'visible' && hasPendingRead && isPinnedToBottom.value) {
            markAsRead();
        }
    });

    /** Record messages that arrived off-screen; they are read later. */
    const registerUnseen = (count: number) => {
        unseenCount.value += count;
        hasPendingRead = true;
    };

    /** Whether reaching the bottom should clear unseen messages / send a read. */
    const needsAcknowledge = (): boolean =>
        unseenCount.value > 0 || hasPendingRead;

    /** The user caught up with the latest messages. */
    const acknowledge = () => {
        unseenCount.value = 0;
        markAsRead();
    };

    /** Forget unseen and pending state (conversation switch or fresh data). */
    const reset = () => {
        hasPendingRead = false;
        unseenCount.value = 0;
    };

    return {
        unseenCount,
        markAsRead,
        registerUnseen,
        needsAcknowledge,
        acknowledge,
        reset,
    };
}
