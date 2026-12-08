import { useStorage } from '@vueuse/core';

/** Collapsed/expanded state of named sections, remembered across visits. */
export function useCollapsedSections(storageKey: string) {
    const collapsed = useStorage<Record<string, boolean>>(storageKey, {});

    const isCollapsed = (key: string): boolean => !!collapsed.value[key];

    const toggle = (key: string) => {
        collapsed.value = { ...collapsed.value, [key]: !collapsed.value[key] };
    };

    return { collapsed, isCollapsed, toggle };
}
