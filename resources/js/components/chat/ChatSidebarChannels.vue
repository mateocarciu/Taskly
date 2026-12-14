<script setup lang="ts">
import ChatSidebarEmptyHint from '@/components/chat/ChatSidebarEmptyHint.vue';
import ChatSidebarSection from '@/components/chat/ChatSidebarSection.vue';
import ConversationListItem from '@/components/chat/ConversationListItem.vue';
import { useRestoredScroll } from '@/composables/chat/sidebar/useRestoredScroll';
import type { ChatConversation, TeamChannelGroup } from '@/types/chat';

defineProps<{
    groups: TeamChannelGroup[];
    activeConversationId: number | null;
    currentUserId: number | undefined;
    isCollapsed: (sectionKey: string) => boolean;
    unreadTotal: (conversations: ChatConversation[]) => number;
    forceOpen: boolean;
}>();

defineEmits<{
    toggle: [sectionKey: string];
    add: [teamId: number];
    select: [conversationId: number];
}>();

const { container, onScroll } = useRestoredScroll(
    'chat.sidebar.scroll.channels',
);
</script>

<template>
    <div
        ref="container"
        class="min-h-0 space-y-4 overflow-y-auto"
        @scroll.passive="onScroll"
    >
        <ChatSidebarSection
            v-for="group in groups"
            :key="`team-${group.team.id}`"
            :title="group.team.name"
            add-label="Create channel"
            :collapsed="isCollapsed(`team-${group.team.id}`)"
            :force-open="forceOpen"
            :unread-count="unreadTotal(group.channels)"
            @toggle="$emit('toggle', `team-${group.team.id}`)"
            @add="$emit('add', group.team.id)"
        >
            <ConversationListItem
                v-for="channel in group.channels"
                :key="channel.id"
                :conversation="channel"
                :active="channel.id === activeConversationId"
                :current-user-id="currentUserId"
                @select="$emit('select', $event)"
            />
            <ChatSidebarEmptyHint
                v-if="group.channels.length === 0"
                message="No channels yet."
                action-label="Create one"
                @action="$emit('add', group.team.id)"
            />
        </ChatSidebarSection>
    </div>
</template>
