<script setup lang="ts">
import DaySeparator from '@/components/chat/DaySeparator.vue';
import MessageItem from '@/components/chat/MessageItem.vue';
import MessageReadReceipts from '@/components/chat/message/MessageReadReceipts.vue';
import { useMessageTimeline } from '@/composables/chat/conversation/useMessageTimeline';
import type {
    ChatMessage,
    ReactionGroup,
    TimelineReceipts,
} from '@/types/chat';

const props = defineProps<{
    /** Loaded messages, oldest first. */
    messages: ChatMessage[];
    conversationId: number;
    canAdminDelete: boolean;
    highlightedId: number | null;
    receipts: TimelineReceipts;
}>();

defineEmits<{
    reply: [message: ChatMessage];
    'jump-to-message': [messageId: number];
    updated: [message: ChatMessage];
    deleted: [messageId: number];
    'reactions-updated': [messageId: number, reactions: ReactionGroup[]];
}>();

const timeline = useMessageTimeline(
    () => props.messages,
    () => props.receipts,
);
</script>

<template>
    <template v-for="entry in timeline" :key="entry.key">
        <DaySeparator
            v-if="entry.kind === 'divider'"
            :label="entry.label"
            :date="entry.date"
        />

        <MessageReadReceipts
            v-else-if="entry.kind === 'receipts'"
            :readers="entry.readers"
            :sent="entry.sent"
        />

        <MessageItem
            v-else
            :message="entry.message"
            :conversation-id="conversationId"
            :grouped="entry.grouped"
            :can-admin-delete="canAdminDelete"
            :highlighted="highlightedId === entry.message.id"
            @reply="$emit('reply', $event)"
            @jump-to-message="$emit('jump-to-message', $event)"
            @updated="$emit('updated', $event)"
            @deleted="$emit('deleted', $event)"
            @reactions-updated="
                (messageId, reactions) =>
                    $emit('reactions-updated', messageId, reactions)
            "
        />
    </template>
</template>
