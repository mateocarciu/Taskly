<script setup lang="ts">
import ChatSidebar from '@/components/chat/ChatSidebar.vue';
import ConversationSkeleton from '@/components/chat/ConversationSkeleton.vue';
import { useConversationVisit } from '@/composables/chat/conversation/useConversationVisit';
import AppLayout from '@/layouts/AppLayout.vue';
import { index as chatIndex, show as chatShow } from '@/routes/chat';
import type { BreadcrumbItem } from '@/types';
import type {
    ChatMessage,
    ConversationActivityKind,
    ConversationActivityPayload,
} from '@/types/chat';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    /** Page title; also the last breadcrumb when a conversation is open. */
    title: string;
    activeConversationId: number | null;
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

const { pendingConversationId, isSlow } = useConversationVisit();

const shownConversationId = computed(
    () => pendingConversationId.value ?? props.activeConversationId,
);

/**
 * List/detail on mobile: the list takes the full width when no conversation is
 * open, and is hidden below md while one is.
 */
const sidebarClass = computed(() =>
    shownConversationId.value === null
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
                :active-conversation-id="shownConversationId"
            />

            <ConversationSkeleton v-if="isSlow" />
            <div v-show="!isSlow" class="flex min-w-0 flex-1">
                <slot />
            </div>
        </div>

        <slot name="overlays" />
    </AppLayout>
</template>
