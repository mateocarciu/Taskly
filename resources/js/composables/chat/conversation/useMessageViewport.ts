import { useChatScroller } from '@/composables/chat/conversation/useChatScroller';
import { useConversationReadState } from '@/composables/chat/conversation/useConversationReadState';
import { useOlderMessages } from '@/composables/chat/conversation/useOlderMessages';
import type { UseMessageViewportOptions } from '@/types/chat';
import { computed } from 'vue';
import { toast } from 'vue-sonner';

/**
 * Coordinates what the user sees of the message log: scroll position, loading older
 * pages (on scroll, to fill the viewport, or to reach a quoted message), unseen
 * messages and marking the conversation read.
 */
export function useMessageViewport(options: UseMessageViewportOptions) {
    const { conversationId, messages } = options;

    const scroll = useChatScroller(options.scroller, options.content);
    const older = useOlderMessages({
        conversationId,
        messages,
        hasMore: options.hasMore,
        prepend: (page) => scroll.preservingScroll(() => options.prepend(page)),
    });
    const read = useConversationReadState(
        conversationId,
        () => messages.value.at(-1)?.id ?? null,
        scroll.isPinnedToBottom,
    );

    const showJumpButton = computed(
        () => read.unseenCount.value > 0 || scroll.isFarFromBottom.value,
    );

    /** Show the latest messages, mark them read, then load until the view overflows. */
    const initialise = async () => {
        await scroll.scrollToBottom();

        // Visiting a conversation does not mark it read server-side: do it once the
        // latest messages are actually on screen (deferred while the tab is hidden).
        read.markAsRead();

        await older.fillViewport(scroll.needsMoreContent);
    };

    /** Abandon loads and forget unseen/highlight state (before replacing messages). */
    const reset = () => {
        older.reset();
        read.reset();
        scroll.clearHighlight();
    };

    /**
     * Follow newly arrived messages when pinned to the bottom (reading the `unread`
     * ones), otherwise count the unread ones as unseen.
     */
    const revealArrivals = (unread: number, behavior: ScrollBehavior) => {
        if (scroll.isPinnedToBottom.value) {
            void scroll.scrollToBottom(behavior);
            if (unread > 0) read.markAsRead();
        } else if (unread > 0) {
            read.registerUnseen(unread);
        }
    };

    const handleScroll = () => {
        if (!scroll.updatePosition()) return;

        if (scroll.isPinnedToBottom.value && read.needsAcknowledge()) {
            read.acknowledge();
        }

        if (scroll.isNearTop() && older.canAutoLoad()) void older.loadOlder();
    };

    const jumpToLatest = () => {
        read.acknowledge();
        void scroll.scrollToBottom('smooth');
    };

    /** Scroll to (and highlight) a message, loading older pages to reach it. */
    const jumpToMessage = async (messageId: number) => {
        if (!(await older.loadBackTo(messageId))) return;

        if (!options.isLoaded(messageId)) {
            toast.error('The original message could not be found.');

            return;
        }

        await scroll.revealMessage(messageId);
    };

    return {
        highlightedId: scroll.highlightedId,
        isLoadingOlder: older.isLoadingOlder,
        unseenCount: read.unseenCount,
        showJumpButton,
        scrollToBottom: scroll.scrollToBottom,
        initialise,
        reset,
        revealArrivals,
        handleScroll,
        jumpToLatest,
        jumpToMessage,
    };
}
