<script setup lang="ts">
import ChatShell from '@/components/chat/ChatShell.vue';
import ConversationHeader from '@/components/chat/ConversationHeader.vue';
import ConversationIntro from '@/components/chat/ConversationIntro.vue';
import MessageInput from '@/components/chat/MessageInput.vue';
import MessageTimeline from '@/components/chat/MessageTimeline.vue';
import NewMessagesPill from '@/components/chat/NewMessagesPill.vue';
import TypingIndicator from '@/components/chat/TypingIndicator.vue';
import { Spinner } from '@/components/ui/spinner';
import { useChatMessages } from '@/composables/chat/conversation/useChatMessages';
import { useConversationSocket } from '@/composables/chat/useChatSocket';
import { useConversationMeta } from '@/composables/chat/useConversationMeta';
import { useMessageViewport } from '@/composables/chat/conversation/useMessageViewport';
import { useReadReceipts } from '@/composables/chat/conversation/useReadReceipts';
import { useServerStateSync } from '@/composables/chat/conversation/useServerStateSync';
import { useTypingIndicator } from '@/composables/chat/conversation/useTypingIndicator';
import type { ChatConversation, ChatMessage } from '@/types/chat';
import type { CursorPagination } from '@/types';
import { router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    conversation: ChatConversation;
    messages: ChatMessage[];
    pagination: CursorPagination;
}>();

const conversationId = computed(() => props.conversation.id);
const { currentUserId, displayTitle, canAdminDelete } = useConversationMeta(
    () => props.conversation,
);

const shell = ref<InstanceType<typeof ChatShell> | null>(null);
const scroller = ref<HTMLElement | null>(null);
const scrollContent = ref<HTMLElement | null>(null);
const messageInput = ref<{ focus: () => void } | null>(null);
const replyTo = ref<ChatMessage | null>(null);

const chat = useChatMessages(props.messages, props.pagination.has_more);
const { messages: loadedMessages, hasMore } = chat;

const viewport = useMessageViewport({
    conversationId,
    messages: loadedMessages,
    hasMore,
    isLoaded: chat.isLoaded,
    prepend: chat.prepend,
    scroller,
    content: scrollContent,
});
const { highlightedId, isLoadingOlder, unseenCount, showJumpButton } = viewport;

const { typers, handleTyping, clearTypers } = useTypingIndicator();

const readReceipts = useReadReceipts(
    () => props.conversation,
    loadedMessages,
    currentUserId,
);
const { receipts } = readReceipts;

// Registered before the server sync so the viewport initialises first on mount.
onMounted(() => void viewport.initialise());

/** Props refreshed from the server when the local state may be stale. */
const server = useServerStateSync('Chat/Show', [
    'conversation',
    'messages',
    'pagination',
]);

const handleSent = (message: ChatMessage) => {
    chat.insert(message);
    replyTo.value = null;
    unseenCount.value = 0;
    void viewport.scrollToBottom('smooth');

    // Our own send is excluded from the sidebar broadcast for this tab (X-Socket-ID).
    if (currentUserId.value !== undefined) {
        shell.value?.applyMessageActivity(
            'created',
            message,
            currentUserId.value,
        );
    }
};

const handleIncoming = (message: ChatMessage) => {
    if (message.conversation_id !== conversationId.value) return;

    readReceipts.applyMessage(message);

    // Typing state is cleared by the sender's is_typing=false event (or expiry).
    if (!chat.insert(message)) return;

    // System messages announce member changes: the header's members are re-read.
    if (message.type === 'system') router.reload({ only: ['conversation'] });

    // Own messages sent from another tab are already read server-side.
    viewport.revealArrivals(
        message.user?.id === currentUserId.value ? 0 : 1,
        'smooth',
    );
};

const handleMessageUpdated = (updated: ChatMessage) => {
    if (updated.conversation_id !== conversationId.value) return;

    chat.replace(updated);
    // Refresh the sidebar preview when the edited message is the latest one.
    shell.value?.applyMessageActivity(
        'updated',
        chat.findLoaded(updated.id) ?? updated,
    );
};

const handleMessageDeleted = (messageId: number) => {
    chat.markDeleted(messageId);
    if (replyTo.value?.id === messageId) replyTo.value = null;

    // markDeleted already blanked the body and set deleted_at.
    const deleted = chat.findLoaded(messageId);
    if (deleted) shell.value?.applyMessageActivity('deleted', deleted);
};

const startReply = async (message: ChatMessage) => {
    replyTo.value = message;
    await nextTick();
    messageInput.value?.focus();
};

useConversationSocket(conversationId, {
    currentUserId,
    onMessageSent: handleIncoming,
    onMessageUpdated: handleMessageUpdated,
    onMessageDeleted: handleMessageDeleted,
    onReconnected: server.catchUp,
    onReactionToggled: chat.updateReactions,
    onUserTyping: handleTyping,
    onConversationRead: readReceipts.applyRead,
});

/** Reset local state from the current props (conversation switch or fresh server data). */
const syncFromProps = (conversationChanged: boolean) => {
    viewport.reset();
    chat.reset(props.messages, props.pagination.has_more);

    if (conversationChanged) {
        replyTo.value = null;
        clearTypers();
    } else if (replyTo.value && !chat.isLoaded(replyTo.value.id)) {
        replyTo.value = null;
    }

    void viewport.initialise();
};

/** Merge a catch-up reload into the loaded messages (see mergeLatestPage). */
const mergeFromProps = () => {
    const arrived = chat.mergeLatestPage(
        props.messages,
        props.pagination.has_more,
    );

    if (arrived === null) {
        syncFromProps(false);

        return;
    }

    if (replyTo.value) {
        const target = chat.findLoaded(replyTo.value.id);
        if (!target || target.deleted_at) replyTo.value = null;
    }

    const unread = arrived.filter(
        (message) => message.user?.id !== currentUserId.value,
    ).length;

    if (unread > 0) viewport.revealArrivals(unread, 'auto');
};

// Inertia may reuse this page component across conversations, and partial reloads
// replace the message props for the current one. Each source is compared on its
// own, so reloads that only refresh conversation meta keep the local state.
watch(
    [() => props.conversation.id, () => props.messages],
    ([nextId], [previousId]) => {
        const conversationChanged = nextId !== previousId;
        const shouldMerge = server.takeMergeRequest() && !conversationChanged;

        if (shouldMerge) {
            mergeFromProps();
        } else {
            syncFromProps(conversationChanged);
        }
    },
);
</script>

<template>
    <ChatShell
        ref="shell"
        :title="displayTitle"
        :active-conversation-id="conversation.id"
    >
        <section
            class="relative flex min-w-0 flex-1 flex-col bg-background"
            :aria-label="`Conversation ${displayTitle}`"
        >
            <ConversationHeader :conversation="conversation" />

            <div class="relative min-h-0 flex-1">
                <div
                    ref="scroller"
                    class="absolute inset-0 overflow-y-auto overscroll-contain [overflow-anchor:none]"
                    role="log"
                    :aria-label="`Messages in ${displayTitle}`"
                    :aria-busy="isLoadingOlder"
                    @scroll.passive="viewport.handleScroll"
                >
                    <div
                        ref="scrollContent"
                        class="flex min-h-full flex-col justify-end pb-3"
                    >
                        <div
                            v-if="hasMore"
                            class="flex h-14 shrink-0 items-center justify-center gap-2 text-xs text-muted-foreground"
                        >
                            <template v-if="isLoadingOlder">
                                <Spinner class="size-3.5" />
                                Loading earlier messages…
                            </template>
                        </div>
                        <ConversationIntro
                            v-else
                            :conversation="conversation"
                        />

                        <MessageTimeline
                            :messages="loadedMessages"
                            :conversation-id="conversation.id"
                            :can-admin-delete="canAdminDelete"
                            :highlighted-id="highlightedId"
                            :receipts="receipts"
                            @reply="startReply"
                            @jump-to-message="viewport.jumpToMessage"
                            @updated="handleMessageUpdated"
                            @deleted="handleMessageDeleted"
                            @reactions-updated="chat.updateReactions"
                        />
                    </div>
                </div>

                <NewMessagesPill
                    :visible="showJumpButton"
                    :unseen-count="unseenCount"
                    @click="viewport.jumpToLatest"
                />
            </div>

            <TypingIndicator :typers="typers" />

            <div class="shrink-0 px-4 pb-4 sm:px-6">
                <MessageInput
                    ref="messageInput"
                    :conversation-id="conversation.id"
                    :placeholder="`Message ${displayTitle}`"
                    :reply-to="replyTo"
                    @sent="handleSent"
                    @cancel-reply="replyTo = null"
                />
            </div>
        </section>
    </ChatShell>
</template>
