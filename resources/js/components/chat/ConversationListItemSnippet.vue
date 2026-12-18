<script setup lang="ts">
import ConversationListItemSeen from '@/components/chat/ConversationListItemSeen.vue';
import ConversationListItemUnreadBadge from '@/components/chat/ConversationListItemUnreadBadge.vue';
import { attachmentSummary, stripChatFormatting } from '@/lib/chatText';
import { DELETED_USER_NAME } from '@/lib/users';
import type { ChatConversation, SidebarDelivery } from '@/types/chat';
import type { UserLabel } from '@/types/users';
import { computed } from 'vue';

interface Props {
    conversation: ChatConversation;
    currentUserId: number | undefined;
    peer?: UserLabel;
    unread: number;
    highlighted: boolean;
    dimmed: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    peer: undefined,
});

const latestMessage = computed(() => props.conversation.latest_message);
const isMuted = computed(() => props.conversation.is_muted ?? false);

const isOwnLatestMessage = computed(() => {
    const author = latestMessage.value?.user;

    return author != null && author.id === props.currentUserId;
});

const snippetText = computed(() =>
    stripChatFormatting(latestMessage.value?.body),
);

const snippetAttachments = computed(() => {
    const count = latestMessage.value?.attachments?.length ?? 0;
    if (count === 0) return '';

    return `Sent ${count > 1 ? attachmentSummary(count) : 'an attachment'}`;
});

const snippetAuthor = computed(() => {
    if (isOwnLatestMessage.value) return 'You';
    if (props.conversation.type !== 'group') return null;

    const user = latestMessage.value?.user;

    return user ? user.name.split(' ')[0] : DELETED_USER_NAME;
});

const snippet = computed(() => {
    const message = latestMessage.value;
    if (!message) return 'No messages yet';

    if (message.deleted_at) return 'Message deleted';
    if (message.type === 'system') return snippetText.value;

    const content = snippetText.value || snippetAttachments.value;

    return snippetAuthor.value === null
        ? content
        : `${snippetAuthor.value}: ${content}`;
});

const snippetClass = computed(() => {
    if (props.highlighted) return 'text-sidebar-foreground/80';

    return props.dimmed ? 'text-muted-foreground/70' : 'text-muted-foreground';
});

/** Only for the current user's own, still visible, latest message in a direct message. */
const delivery = computed<SidebarDelivery | null>(() => {
    const message = latestMessage.value;

    if (props.conversation.type !== 'direct' || !props.peer || !message) {
        return null;
    }
    if (message.type === 'system' || message.deleted_at) return null;
    if (!isOwnLatestMessage.value) return null;

    const peerMarker = props.conversation.peer_last_read_message_id ?? 0;

    return {
        peer: props.peer,
        state: peerMarker >= message.id ? 'seen' : 'sent',
    };
});
</script>

<template>
    <span class="mt-0.5 flex h-4 items-center gap-2">
        <span
            class="min-w-0 flex-1 truncate text-xs font-normal"
            :class="snippetClass"
        >
            {{ snippet }}
        </span>
        <ConversationListItemSeen
            v-if="delivery"
            :delivery="delivery"
            :dimmed="dimmed"
        />
        <ConversationListItemUnreadBadge
            v-if="unread > 0"
            :count="unread"
            :muted="isMuted"
        />
    </span>
</template>
