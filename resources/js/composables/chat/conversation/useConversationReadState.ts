import { socketHeaders } from '@/composables/chat/useChatSocket';
import { read } from '@/routes/conversations';
import { useHttp } from '@inertiajs/vue3';
import { useDocumentVisibility, useThrottleFn } from '@vueuse/core';
import { ref, watch, type Ref } from 'vue';

/** Minimum delay between two read receipts sent to the server. */
const READ_THROTTLE_MS = 2000;

/**
 * Read receipts and unseen messages of the open conversation. Receipts are throttled
 * and deferred while the tab is hidden (or failed), then sent once the tab is visible
 * again with the view pinned to the latest messages.
 */
export function useConversationReadState(
    conversationId: Ref<number>,
    isPinnedToBottom: Ref<boolean>,
) {
    const http = useHttp({});
    const visibility = useDocumentVisibility();
    /** Messages received while scrolled away from the bottom. */
    const unseenCount = ref(0);
    let hasPendingRead = false;

    const markAsRead = useThrottleFn(
        () => {
            if (visibility.value !== 'visible') {
                hasPendingRead = true;

                return;
            }

            hasPendingRead = false;
            http.post(read.url(conversationId.value), {
                headers: socketHeaders(),
            }).catch(() => {
                hasPendingRead = true;
            });
        },
        READ_THROTTLE_MS,
        true,
        true,
    );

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

    /** Whether reaching the bottom should clear unseen messages / send a receipt. */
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
