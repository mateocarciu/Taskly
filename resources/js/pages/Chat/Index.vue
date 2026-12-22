<script setup lang="ts">
import ChatEmptyState from '@/components/chat/ChatEmptyState.vue';
import ChatShell from '@/components/chat/ChatShell.vue';
import NewConversationModal from '@/components/chat/NewConversationModal.vue';
import { useSidebarStore } from '@/composables/chat/sidebar/useSidebarStore';
import type { ConversationMode } from '@/types/chat';
import { computed, ref } from 'vue';

const { directMessages, channelGroups } = useSidebarStore();

const isModalOpen = ref(false);
const modalMode = ref<ConversationMode>('direct');

const conversationCount = computed(
    () =>
        directMessages.value.length +
        channelGroups.value.reduce(
            (total, group) => total + group.channels.length,
            0,
        ),
);

const openModal = (mode: ConversationMode) => {
    modalMode.value = mode;
    isModalOpen.value = true;
};
</script>

<template>
    <ChatShell title="Chat" :active-conversation-id="null">
        <ChatEmptyState
            :conversation-count="conversationCount"
            @start="openModal"
        />

        <template #overlays>
            <NewConversationModal
                v-model:open="isModalOpen"
                :initial-mode="modalMode"
            />
        </template>
    </ChatShell>
</template>
