import { untitledGroupName } from '@/lib/chatText';
import type { ChatConversation } from '@/types/chat';
import { usePage } from '@inertiajs/vue3';
import { computed, toValue, type MaybeRefOrGetter } from 'vue';

/**
 * Derived display data and permissions of a conversation for the current user:
 * title, type flags and role-based capabilities. Only a preview of the participants
 * is known here; the full list is loaded on demand.
 */
export function useConversationMeta(
    conversation: MaybeRefOrGetter<ChatConversation>,
) {
    const page = usePage();

    const currentUserId = computed<number | undefined>(
        () => page.props.auth.user?.id,
    );

    const otherParticipants = computed(() =>
        toValue(conversation).participant_preview.filter(
            (user) => user.id !== currentUserId.value,
        ),
    );

    const otherCount = computed(() =>
        Math.max(toValue(conversation).participant_count - 1, 0),
    );

    const isChannel = computed(() => toValue(conversation).type === 'channel');
    const isDirect = computed(() => toValue(conversation).type === 'direct');

    const conversationTitle = computed(() => {
        if (isDirect.value) {
            return otherParticipants.value[0]?.name ?? 'Direct message';
        }

        const { name } = toValue(conversation);
        if (name) return name;

        return untitledGroupName(
            otherParticipants.value.map((user) => user.name),
            otherCount.value,
            'Group conversation',
        );
    });

    /** The title as shown in headings: channels are prefixed with `#`. */
    const displayTitle = computed(() =>
        isChannel.value
            ? `#${conversationTitle.value}`
            : conversationTitle.value,
    );

    const memberCountLabel = computed(() => {
        const count = toValue(conversation).participant_count;

        return `${count} ${count === 1 ? 'member' : 'members'}`;
    });

    const currentRole = computed(() => toValue(conversation).role);

    /** Mirrors MessagePolicy::delete: admins moderate groups and channels, never DMs. */
    const canAdminDelete = computed(
        () => !isDirect.value && currentRole.value === 'admin',
    );

    /**
     * Mirrors ConversationPolicy::addParticipant: any group participant, or a channel
     * admin participant (admin rights come from the participant role only).
     */
    const canAddMembers = computed(() => {
        const { type } = toValue(conversation);
        if (type === 'group') return true;
        if (type !== 'channel') return false;

        return currentRole.value === 'admin';
    });

    return {
        currentUserId,
        otherParticipants,
        otherCount,
        isChannel,
        isDirect,
        conversationTitle,
        displayTitle,
        memberCountLabel,
        canAdminDelete,
        canAddMembers,
    };
}
