import type { UserLabel } from '@/types/users';
import { computed, ref, toValue, type MaybeRefOrGetter } from 'vue';

/**
 * Names the user behind a picked id. A paginated picker may not have loaded that
 * person, so the name comes from the last pick made here, or else from what the
 * caller already knows (e.g. a task's assignee, resolved by the server).
 */
export function useResolvedUser(
    userId: MaybeRefOrGetter<number | null>,
    known: MaybeRefOrGetter<UserLabel | null | undefined>,
) {
    const picked = ref<UserLabel | null>(null);

    const user = computed<UserLabel | null>(() => {
        const id = toValue(userId);
        if (id === null) return null;
        if (picked.value?.id === id) return picked.value;

        const fallback = toValue(known);

        return fallback?.id === id ? fallback : null;
    });

    const remember = (label: UserLabel | null) => {
        picked.value = label;
    };

    return { user, remember };
}
