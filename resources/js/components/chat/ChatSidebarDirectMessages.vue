<script setup lang="ts">
import ChatSidebarEmptyHint from '@/components/chat/ChatSidebarEmptyHint.vue';
import ChatSidebarSection from '@/components/chat/ChatSidebarSection.vue';
import ConversationListItem from '@/components/chat/ConversationListItem.vue';
import { Spinner } from '@/components/ui/spinner';
import { useRestoredScroll } from '@/composables/chat/sidebar/useRestoredScroll';
import type { ChatConversation } from '@/types/chat';
import { useInfiniteScroll } from '@vueuse/core';

const props = defineProps<{
    conversations: ChatConversation[];
    activeConversationId: number | null;
    currentUserId: number | undefined;
    unreadCount: number;
    collapsed: boolean;
    forceOpen: boolean;
    hasMore: boolean;
    isLoadingMore: boolean;
    loadMore: () => Promise<void>;
}>();

defineEmits<{
    toggle: [];
    add: [];
    select: [conversationId: number];
}>();

const { container, onScroll } = useRestoredScroll('chat.sidebar.scroll.direct');

useInfiniteScroll(container, () => props.loadMore(), {
    distance: 200,
    canLoadMore: () => props.hasMore && (props.forceOpen || !props.collapsed),
});
</script>

<template>
    <div
        ref="container"
        class="min-h-0 overflow-y-auto"
        @scroll.passive="onScroll"
    >
        <ChatSidebarSection
            title="Direct messages"
            add-label="New message"
            :collapsed="collapsed"
            :force-open="forceOpen"
            :unread-count="unreadCount"
            @toggle="$emit('toggle')"
            @add="$emit('add')"
        >
            <ConversationListItem
                v-for="conversation in conversations"
                :key="conversation.id"
                :conversation="conversation"
                :active="conversation.id === activeConversationId"
                :current-user-id="currentUserId"
                @select="$emit('select', $event)"
            />
            <div v-if="isLoadingMore" class="flex justify-center py-2">
                <Spinner class="size-4 text-muted-foreground" />
            </div>
            <ChatSidebarEmptyHint
                v-else-if="conversations.length === 0"
                message="No messages yet."
                action-label="Start a conversation"
                @action="$emit('add')"
            />
        </ChatSidebarSection>
    </div>
</template>
