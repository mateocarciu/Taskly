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

    const directPeer = computed(() =>
        isDirect.value ? (otherParticipants.value[0] ?? null) : null,
    );

    const conversationTitle = computed(() => {
        if (isDirect.value) {
            return directPeer.value?.name ?? 'Direct message';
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

    /**
     * A channel participant's role mirrors the instance role (see ChannelMembershipService),
     * so "admin" means a group's admin, or an owner or admin of the instance in a channel.
     */
    const isAdmin = computed(() => currentRole.value === 'admin');

    // Only private channels have a hand-picked member list; a public one's is its team.
    const hasManagedMembers = computed(() => {
        const { type, is_private } = toValue(conversation);

        return type === 'group' || (type === 'channel' && is_private);
    });

    /** Mirrors MessagePolicy::delete: admins moderate groups and channels, never DMs. */
    const canAdminDelete = computed(() => !isDirect.value && isAdmin.value);

    /** Mirrors ConversationPolicy::removeParticipant, which also spares fellow admins. */
    const canRemoveMembers = computed(
        () => hasManagedMembers.value && isAdmin.value,
    );

    /** Mirrors ConversationPolicy::addParticipant: any group participant, or an admin. */
    const canAddMembers = computed(
        () => toValue(conversation).type === 'group' || canRemoveMembers.value,
    );

    /**
     * Mirrors ConversationPolicy::leave: owners and admins belong to every channel, and a
     * public channel's members are its team.
     */
    const canLeave = computed(() => {
        const { type, is_private } = toValue(conversation);

        return (
            type === 'group' ||
            (type === 'channel' && is_private && !isAdmin.value)
        );
    });

    return {
        currentUserId,
        otherParticipants,
        otherCount,
        isChannel,
        isDirect,
        directPeer,
        conversationTitle,
        displayTitle,
        memberCountLabel,
        canAdminDelete,
        canAddMembers,
        canRemoveMembers,
        canLeave,
    };
}
