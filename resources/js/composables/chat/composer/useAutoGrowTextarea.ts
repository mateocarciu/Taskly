import type { Ref } from 'vue';

/**
 * Grows a textarea with its content up to `maxHeight` pixels, then scrolls.
 */
export function useAutoGrowTextarea(
    textareaRef: Ref<HTMLTextAreaElement | null>,
    maxHeight: number,
) {
    const resize = () => {
        const el = textareaRef.value;

        if (!el) {
            return;
        }

        el.style.height = 'auto';
        el.style.height = `${Math.min(el.scrollHeight, maxHeight)}px`;
        el.style.overflowY = el.scrollHeight > maxHeight ? 'auto' : 'hidden';
    };

    return { resize };
}
