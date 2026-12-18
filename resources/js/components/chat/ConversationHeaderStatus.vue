<script setup lang="ts">
import {
    usePresenceStore,
    useWatchedPresence,
} from '@/composables/chat/presence/usePresenceStore';
import { useConversationMeta } from '@/composables/chat/useConversationMeta';
import { relativeMinutesAgo } from '@/composables/useDateFormatter';
import type { ChatConversation } from '@/types/chat';
import { useNow } from '@vueuse/core';
import { computed } from 'vue';

const props = defineProps<{
    conversation: ChatConversation;
}>();

const { isDirect, directPeer, memberCountLabel } = useConversationMeta(
    () => props.conversation,
);
const { isOnline, lastSeenAt } = usePresenceStore();
const now = useNow({ interval: 60_000 });

const peerId = computed(() => directPeer.value?.id ?? null);

useWatchedPresence(() => (peerId.value === null ? [] : [peerId.value]));

const activity = computed(() => {
    if (peerId.value === null) return null;
    if (isOnline(peerId.value)) return 'Active now';

    const lastSeen = lastSeenAt(peerId.value);

    return lastSeen
        ? `Active ${relativeMinutesAgo(lastSeen, now.value)}`
        : null;
});

const fallback = computed(() => {
    if (props.conversation.description) return props.conversation.description;

    return isDirect.value ? 'Direct message' : memberCountLabel.value;
});
</script>

<template>
    <p class="truncate text-xs leading-tight text-muted-foreground">
        {{ activity ?? fallback }}
    </p>
</template>
