<script setup lang="ts">
import ChatSidebar from '@/components/chat/ChatSidebar.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { index as chatIndex, show as chatShow } from '@/routes/chat';
import type { BreadcrumbItem } from '@/types';
import type {
    ChatConversation,
    ChatMessage,
    ChatUser,
    TeamChannelGroup,
    ConversationActivityKind,
    ConversationActivityPayload,
} from '@/types/chat';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    /** Page title; also the last breadcrumb when a conversation is open. */
    title: string;
    activeConversationId: number | null;
    direct: ChatConversation[];
    groups: ChatConversation[];
    channelGroups: TeamChannelGroup[];
    users: ChatUser[];
}>();

/**
 * Viewport height minus the app header (h-16, h-12 when the sidebar is
 * collapsed to icons) and the inset layout margins (m-2) on desktop.
 */
const chatHeightClass =
    'h-[calc(100svh-4rem)] md:h-[calc(100svh-5rem)] md:group-has-data-[collapsible=icon]/sidebar-wrapper:h-[calc(100svh-4rem)]';

const breadcrumbs = computed<BreadcrumbItem[]>(() => {
    const items: BreadcrumbItem[] = [{ title: 'Chat', href: chatIndex().url }];

    if (props.activeConversationId !== null) {
        items.push({
            title: props.title,
            href: chatShow(props.activeConversationId).url,
        });
    }

    return items;
});

/**
 * List/detail on mobile: the list takes the full width when no conversation is
 * open, and is hidden below md while one is.
 */
const sidebarClass = computed(() =>
    props.activeConversationId === null
        ? 'flex w-full md:w-72'
        : 'hidden md:flex',
);

const sidebar = ref<{
    applyActivity: (payload: ConversationActivityPayload) => void;
} | null>(null);

/**
 * Forwards a message's activity to the sidebar lists (latest preview, ordering,
 * unread state). The sender defaults to the author: it only matters for new
 * messages, and the author may be gone (deleted account).
 */
const applyMessageActivity = (
    kind: ConversationActivityKind,
    message: ChatMessage,
    senderId: number = message.user?.id ?? 0,
) => {
    sidebar.value?.applyActivity({
        kind,
        conversation_id: message.conversation_id,
        sender_id: senderId,
        latest_message: message,
    });
};

defineExpose({ applyMessageActivity });
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div :class="['flex overflow-hidden md:rounded-b-xl', chatHeightClass]">
            <ChatSidebar
                ref="sidebar"
                :class="sidebarClass"
                :active-conversation-id="activeConversationId"
                :direct="direct"
                :groups="groups"
                :channel-groups="channelGroups"
                :users="users"
            />

            <slot />
        </div>

        <slot name="overlays" />
    </AppLayout>
</template>
