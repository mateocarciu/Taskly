<script setup lang="ts">
import ChatEmptyState from '@/components/chat/ChatEmptyState.vue';
import ChatShell from '@/components/chat/ChatShell.vue';
import NewConversationModal from '@/components/chat/NewConversationModal.vue';
import { useSocketReconnect } from '@/composables/chat/useChatSocket';
import type {
    ChatConversation,
    ChatUser,
    TeamChannelGroup,
    ConversationMode,
} from '@/types/chat';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    direct: ChatConversation[];
    groups: ChatConversation[];
    channelGroups: TeamChannelGroup[];
    users: ChatUser[];
}>();

const isModalOpen = ref(false);
const modalMode = ref<ConversationMode>('direct');

const conversationCount = computed(
    () =>
        props.direct.length +
        props.groups.length +
        props.channelGroups.reduce(
            (total, group) => total + group.channels.length,
            0,
        ),
);

const openModal = (mode: ConversationMode) => {
    modalMode.value = mode;
    isModalOpen.value = true;
};

// Sidebar activity broadcast while the socket was down is lost: refetch the lists.
useSocketReconnect(() => {
    router.reload({ only: ['direct', 'groups', 'channelGroups'] });
});
</script>

<template>
    <ChatShell
        title="Chat"
        :active-conversation-id="null"
        :direct="direct"
        :groups="groups"
        :channel-groups="channelGroups"
        :users="users"
    >
        <ChatEmptyState
            :conversation-count="conversationCount"
            @start="openModal"
        />

        <template #overlays>
            <NewConversationModal
                v-model:open="isModalOpen"
                :users="users"
                :initial-mode="modalMode"
            />
        </template>
    </ChatShell>
</template>
