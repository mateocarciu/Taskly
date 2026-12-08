<script setup lang="ts">
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog.vue';
import MessageBodyContent from '@/components/chat/MessageBodyContent.vue';
import MessageAttachments from '@/components/chat/message/MessageAttachments.vue';
import MessageEditForm from '@/components/chat/message/MessageEditForm.vue';
import MessageEditedBadge from '@/components/chat/message/MessageEditedBadge.vue';
import MessageGutter from '@/components/chat/message/MessageGutter.vue';
import MessageHeader from '@/components/chat/message/MessageHeader.vue';
import MessageReactions from '@/components/chat/message/MessageReactions.vue';
import MessageReplyQuote from '@/components/chat/message/MessageReplyQuote.vue';
import MessageToolbar from '@/components/chat/message/MessageToolbar.vue';
import { useMessageActions } from '@/composables/chat/message/useMessageActions';
import type { ChatMessage, ReactionGroup } from '@/types/chat';
import { usePage } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        message: ChatMessage;
        conversationId: number;
        grouped?: boolean;
        canAdminDelete?: boolean;
        highlighted?: boolean;
    }>(),
    {
        grouped: false,
        canAdminDelete: false,
        highlighted: false,
    },
);

const emit = defineEmits<{
    reply: [message: ChatMessage];
    'jump-to-message': [messageId: number];
    updated: [message: ChatMessage];
    deleted: [messageId: number];
    'reactions-updated': [messageId: number, reactions: ReactionGroup[]];
}>();

const page = usePage();
const currentUserId = computed(() => page.props.auth.user?.id);
const isOwnMessage = computed(
    () => props.message.user?.id === currentUserId.value,
);
const canDelete = computed(() => isOwnMessage.value || props.canAdminDelete);
const isReplyingToMe = computed(
    () =>
        Boolean(props.message.reply_to?.user?.id) &&
        props.message.reply_to?.user?.id === currentUserId.value,
);

/** Emojis the current user has reacted with on this message. */
const reactedEmojis = computed(() =>
    (props.message.reactions ?? [])
        .filter((group) =>
            group.users?.some((u) => u.id === currentUserId.value),
        )
        .map((group) => group.emoji),
);

const {
    isEditing,
    showDeleteConfirm,
    editHttp,
    deleteHttp,
    toggleReaction,
    startEditing: beginEditing,
    cancelEditing,
    saveEdit,
    confirmDelete,
} = useMessageActions({
    message: () => props.message,
    conversationId: () => props.conversationId,
    onUpdated: (message) => emit('updated', message),
    onDeleted: (messageId) => emit('deleted', messageId),
    onReactionsUpdated: (messageId, reactions) =>
        emit('reactions-updated', messageId, reactions),
});

const editFormRef = ref<InstanceType<typeof MessageEditForm> | null>(null);

// The form only mounts once editing starts, so wait a tick for its ref.
const focusEditForm = () => {
    nextTick(() => editFormRef.value?.focus());
};

const startEditing = () => {
    beginEditing();
    focusEditForm();
};

/**
 * The actions menu normally returns focus to its trigger when it closes, but
 * the toolbar is gone while editing and the delete dialog manages its own
 * focus, so don't let the menu steal focus from either.
 */
const handleActionsMenuCloseAutoFocus = (event: Event) => {
    if (isEditing.value) {
        event.preventDefault();
        focusEditForm();
    } else if (showDeleteConfirm.value) {
        event.preventDefault();
    }
};

defineExpose({ startEditing });
</script>

<template>
    <div
        v-if="message.type === 'system'"
        :id="`message-${message.id}`"
        class="my-2 flex items-center justify-center px-4 text-center"
    >
        <span
            class="rounded-full bg-muted/60 px-3 py-1 text-xs text-muted-foreground"
        >
            {{ message.body }}
        </span>
    </div>

    <div
        v-else-if="message.deleted_at"
        :id="`message-${message.id}`"
        class="flex items-center gap-3 px-4 py-1.5 text-xs text-muted-foreground/75 italic sm:px-6"
    >
        <div
            class="flex size-9 shrink-0 items-center justify-center rounded-full border border-dashed border-border bg-muted/40 text-[11px]"
        >
            <Trash2 class="size-3.5 text-muted-foreground/60" />
        </div>
        <span>This message was deleted.</span>
    </div>

    <div
        v-else
        :id="`message-${message.id}`"
        class="group/msg relative px-4 transition-colors duration-200 sm:px-6"
        :class="[
            grouped ? 'py-0.5' : 'pt-2.5 pb-1',
            isEditing ? 'bg-muted/50 py-2' : 'hover:bg-muted/40',
            isReplyingToMe
                ? 'border-l-2 border-l-amber-500/80 bg-amber-500/[0.06] hover:bg-amber-500/[0.1] dark:bg-amber-400/[0.06] dark:hover:bg-amber-400/[0.1]'
                : '',
            highlighted
                ? 'bg-primary/10 ring-1 ring-primary/30 ring-inset'
                : '',
        ]"
    >
        <MessageReplyQuote
            v-if="message.reply_to"
            :reply-to="message.reply_to"
            @jump="emit('jump-to-message', $event)"
        />

        <div class="flex items-start gap-3">
            <MessageGutter :message="message" :grouped="grouped" />

            <!-- On touch screens the compact actions button sits top-right; keep content clear of it. -->
            <div
                class="min-w-0 flex-1"
                :class="{ 'pointer-coarse:pr-7': !isEditing }"
            >
                <MessageHeader v-if="!grouped" :message="message" />

                <MessageEditForm
                    v-if="isEditing"
                    ref="editFormRef"
                    v-model="editHttp.body"
                    :error="editHttp.errors.body"
                    :processing="editHttp.processing"
                    @save="saveEdit"
                    @cancel="cancelEditing"
                />

                <div v-else class="flex items-baseline gap-1.5">
                    <MessageBodyContent
                        v-if="message.body"
                        :body="message.body"
                        class="min-w-0 flex-1"
                    />
                    <MessageEditedBadge
                        v-if="grouped && message.edited_at"
                        :edited-at="message.edited_at"
                        class="shrink-0"
                    />
                </div>

                <MessageAttachments
                    v-if="message.attachments && message.attachments.length > 0"
                    :attachments="message.attachments"
                />

                <MessageReactions
                    v-if="message.reactions && message.reactions.length > 0"
                    :reactions="message.reactions"
                    :reacted-emojis="reactedEmojis"
                    :current-user-id="currentUserId"
                    @toggle="toggleReaction"
                />
            </div>
        </div>

        <MessageToolbar
            v-if="!isEditing"
            :reacted-emojis="reactedEmojis"
            :can-edit="isOwnMessage"
            :can-delete="canDelete"
            @react="toggleReaction"
            @reply="emit('reply', message)"
            @edit="startEditing"
            @delete="showDeleteConfirm = true"
            @menu-close-auto-focus="handleActionsMenuCloseAutoFocus"
        />

        <ConfirmDeleteDialog
            v-model:open="showDeleteConfirm"
            title="Delete message"
            description="Are you sure you want to delete this message? This action cannot be undone."
            confirm-text="Delete"
            :processing="deleteHttp.processing"
            @confirm="confirmDelete"
        />
    </div>
</template>
