import type { UserLabel } from '@/types/users';
import { ref, watch } from 'vue';

/**
 * The people picked in a form, kept as objects so their names stay known when the
 * paginated picker no longer shows them. Their ids are handed to `syncIds`
 * synchronously, so a submit right after a pick (double-click) already sends them.
 */
export function useSelectedUsers(syncIds: (ids: number[]) => void) {
    const selectedUsers = ref<UserLabel[]>([]);

    watch(selectedUsers, (users) => syncIds(users.map((user) => user.id)), {
        flush: 'sync',
    });

    return selectedUsers;
}
