import { useResizeObserver } from '@vueuse/core';
import { nextTick, onBeforeUnmount, ref, type Ref } from 'vue';

/** Within this distance of the bottom, the view follows new content. */
const PINNED_THRESHOLD_PX = 80;
/** Beyond this distance from the bottom, the "jump to latest" pill shows. */
const JUMP_BUTTON_THRESHOLD_PX = 400;
/** Within this distance of the top (or of overflowing), older pages are loaded. */
const LOAD_OLDER_THRESHOLD_PX = 300;
const HIGHLIGHT_DURATION_MS = 2000;
/** Beyond this many viewport heights from the bottom, scrolling to it jumps instead of animating. */
const SMOOTH_SCROLL_MAX_SCREENS = 2;

/**
 * Scroll behaviour of a bottom-anchored message log: tracks whether the view is
 * pinned to (or far from) the bottom, keeps it pinned while content grows, keeps
 * the visible messages in place when older ones are prepended, and reveals and
 * briefly highlights a given message.
 */
export function useChatScroller(
    scroller: Ref<HTMLElement | null>,
    content: Ref<HTMLElement | null>,
) {
    const isPinnedToBottom = ref(true);
    const isFarFromBottom = ref(false);
    const highlightedId = ref<number | null>(null);
    let highlightTimer: ReturnType<typeof setTimeout> | undefined;

    /** Recompute the position flags. Returns false when there is no scroller. */
    const updatePosition = (): boolean => {
        const element = scroller.value;
        if (!element) return false;

        const distance =
            element.scrollHeight - element.scrollTop - element.clientHeight;

        isPinnedToBottom.value = distance < PINNED_THRESHOLD_PX;
        isFarFromBottom.value = distance > JUMP_BUTTON_THRESHOLD_PX;

        return true;
    };

    /** Whether the user scrolled close enough to the top to load older messages. */
    const isNearTop = (): boolean =>
        (scroller.value?.scrollTop ?? Infinity) < LOAD_OLDER_THRESHOLD_PX;

    /** Whether the content does not (sufficiently) overflow the viewport yet. */
    const needsMoreContent = (): boolean => {
        const element = scroller.value;

        return (
            !!element &&
            element.scrollHeight <=
                element.clientHeight + LOAD_OLDER_THRESHOLD_PX
        );
    };

    const scrollToBottom = async (behavior: ScrollBehavior = 'auto') => {
        await nextTick();

        const element = scroller.value;
        if (!element) return;

        const distance =
            element.scrollHeight - element.scrollTop - element.clientHeight;
        const isFar =
            distance > element.clientHeight * SMOOTH_SCROLL_MAX_SCREENS;

        element.scrollTo({
            top: element.scrollHeight,
            behavior: isFar ? 'auto' : behavior,
        });
        isPinnedToBottom.value = true;
        isFarFromBottom.value = false;
    };

    /** Run a mutation that prepends content, keeping the visible content in place. */
    const preservingScroll = async (mutate: () => void) => {
        const element = scroller.value;
        const previousHeight = element?.scrollHeight ?? 0;
        const previousTop = element?.scrollTop ?? 0;

        mutate();
        await nextTick();

        if (element) {
            element.scrollTop =
                previousTop + (element.scrollHeight - previousHeight);
        }
    };

    const clearHighlight = () => {
        clearTimeout(highlightTimer);
        highlightedId.value = null;
    };

    const highlight = (messageId: number) => {
        clearTimeout(highlightTimer);
        highlightedId.value = messageId;
        highlightTimer = setTimeout(() => {
            highlightedId.value = null;
        }, HIGHLIGHT_DURATION_MS);
    };

    /** Center a rendered message (`#message-{id}`) in the view and highlight it. */
    const revealMessage = async (messageId: number) => {
        await nextTick();
        document
            .getElementById(`message-${messageId}`)
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        highlight(messageId);
    };

    // Keep the view pinned to the bottom when content grows (images loading, edits...).
    useResizeObserver(content, () => {
        if (isPinnedToBottom.value && scroller.value) {
            scroller.value.scrollTop = scroller.value.scrollHeight;
        }
    });

    onBeforeUnmount(() => clearTimeout(highlightTimer));

    return {
        isPinnedToBottom,
        isFarFromBottom,
        highlightedId,
        updatePosition,
        isNearTop,
        needsMoreContent,
        scrollToBottom,
        preservingScroll,
        clearHighlight,
        revealMessage,
    };
}
