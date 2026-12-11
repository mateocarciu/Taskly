import { useSessionStorage } from '@vueuse/core';
import { nextTick, onMounted, ref } from 'vue';

/**
 * Keep a scroll container's position stable across Inertia visits, then make
 * sure the current item (`aria-current="page"`) is visible.
 */
export function useRestoredScroll(storageKey: string) {
    const container = ref<HTMLElement | null>(null);
    const savedScrollTop = useSessionStorage(storageKey, 0);

    const onScroll = () => {
        if (container.value) savedScrollTop.value = container.value.scrollTop;
    };

    onMounted(async () => {
        await nextTick();
        const element = container.value;
        if (!element) return;

        element.scrollTop = savedScrollTop.value;
        element
            .querySelector('[aria-current="page"]')
            ?.scrollIntoView({ block: 'nearest' });
    });

    return { container, onScroll };
}
