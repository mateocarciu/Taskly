import { socketHeaders } from '@/composables/chat/useChatSocket';
import { typing } from '@/routes/conversations';
import { useHttp } from '@inertiajs/vue3';
import { onBeforeUnmount, watch } from 'vue';

const TYPING_THROTTLE_MS = 3000;
const TYPING_IDLE_MS = 3000;

/**
 * Broadcasts the current user's typing state for a conversation: `true` at most
 * once per throttle window while typing, `false` after an idle period, when the
 * text is cleared, on stop(), on conversation change and on unmount.
 */
export function useTypingBroadcast(conversationId: () => number) {
    const typingHttp = useHttp<{ is_typing: boolean }>({ is_typing: false });

    let lastSentAt = 0;
    let idleTimer: ReturnType<typeof setTimeout> | null = null;
    /** Conversation the last `true` was sent to, or null when not typing. */
    let activeConversationId: number | null = null;

    const post = (id: number, isTyping: boolean) => {
        typingHttp.is_typing = isTyping;
        typingHttp
            .post(typing.url({ conversation: id }), {
                headers: socketHeaders(),
            })
            .catch(() => {
                // Typing indicators are best-effort.
            });
    };

    const stopTyping = () => {
        if (idleTimer) {
            clearTimeout(idleTimer);
            idleTimer = null;
        }

        if (activeConversationId !== null) {
            post(activeConversationId, false);
        }

        activeConversationId = null;
        lastSentAt = 0;
    };

    /** Call on every edit with the current text. */
    const notifyTyping = (text: string) => {
        if (text.trim() === '') {
            stopTyping();

            return;
        }

        const id = conversationId();
        const now = Date.now();

        if (
            activeConversationId !== id ||
            now - lastSentAt >= TYPING_THROTTLE_MS
        ) {
            activeConversationId = id;
            lastSentAt = now;
            post(id, true);
        }

        if (idleTimer) {
            clearTimeout(idleTimer);
        }

        idleTimer = setTimeout(stopTyping, TYPING_IDLE_MS);
    };

    watch(conversationId, stopTyping);
    onBeforeUnmount(stopTyping);

    return { notifyTyping, stopTyping };
}
