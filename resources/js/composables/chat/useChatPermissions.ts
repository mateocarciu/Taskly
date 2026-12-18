import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** Mirrors ConversationPolicy::createChannel: owners and admins manage channels. */
export function useChatPermissions() {
    const page = usePage();

    const canCreateChannels = computed(() => {
        const role = page.props.auth.user?.role;

        return role === 'owner' || role === 'admin';
    });

    return { canCreateChannels };
}
