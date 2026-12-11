<script setup lang="ts">
import ComposerAttachmentList from '@/components/chat/composer/ComposerAttachmentList.vue';
import ComposerDropOverlay from '@/components/chat/composer/ComposerDropOverlay.vue';
import ComposerReplyBar from '@/components/chat/composer/ComposerReplyBar.vue';
import ComposerToolbar from '@/components/chat/composer/ComposerToolbar.vue';
import InputError from '@/components/InputError.vue';
import { useAutoGrowTextarea } from '@/composables/chat/composer/useAutoGrowTextarea';
import { socketHeaders } from '@/composables/chat/useChatSocket';
import {
    MAX_FILES,
    useComposerAttachments,
} from '@/composables/chat/composer/useComposerAttachments';
import { useTypingBroadcast } from '@/composables/chat/composer/useTypingBroadcast';
import messages from '@/routes/conversations/messages';
import type { ChatMessage } from '@/types/chat';
import type { Errors } from '@inertiajs/core';
import { useHttp } from '@inertiajs/vue3';
import { useMediaQuery } from '@vueuse/core';
import { computed, nextTick, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

interface Props {
    conversationId: number;
    placeholder?: string;
    replyTo?: ChatMessage | null;
    disabled?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    placeholder: 'Write a message…',
    replyTo: null,
    disabled: false,
});

const emit = defineEmits<{
    sent: [message: ChatMessage];
    'cancel-reply': [];
}>();

const MAX_TEXTAREA_HEIGHT = 208;

const textareaRef = ref<HTMLTextAreaElement | null>(null);
const errorMessage = ref<string | null>(null);

const focus = () => {
    nextTick(() => textareaRef.value?.focus());
};

const { resize: resizeTextarea } = useAutoGrowTextarea(
    textareaRef,
    MAX_TEXTAREA_HEIGHT,
);
const { notifyTyping, stopTyping } = useTypingBroadcast(
    () => props.conversationId,
);
const attachments = useComposerAttachments({
    isDisabled: () => props.disabled,
    onAdded: () => {
        errorMessage.value = null;
        focus();
    },
});
const { pendingFiles, submittingFileIds, isDragging } = attachments;

const sendHttp = useHttp<{ body: string }, ChatMessage>({ body: '' });
sendHttp.transform((data) => ({
    body: data.body,
    parent_id: props.replyTo?.id ?? null,
    attachments: attachments.submittingFiles(),
}));

/**
 * On touch devices the on-screen keyboard's Enter key inserts a new line (as in
 * native messaging apps) and only the send button sends.
 */
const isCoarsePointer = useMediaQuery('(pointer: coarse)');

const hasContent = computed(
    () => sendHttp.body.trim().length > 0 || pendingFiles.value.length > 0,
);
const canSend = computed(
    () => hasContent.value && !props.disabled && !sendHttp.processing,
);
/** Files of the in-flight send, shown as busy and not removable. */
const busyFileIds = computed<ReadonlySet<string>>(() =>
    sendHttp.processing ? submittingFileIds.value : new Set(),
);

const handleInput = () => {
    resizeTextarea();
    errorMessage.value = null;
    notifyTyping(sendHttp.body);
};

const handleKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && props.replyTo) {
        event.preventDefault();
        emit('cancel-reply');

        return;
    }

    if (event.key !== 'Enter' || event.shiftKey || isCoarsePointer.value) {
        return;
    }

    // Enter confirming an IME composition must not send. Safari reports the
    // confirming keydown with isComposing=false but keyCode 229.
    if (event.isComposing || event.keyCode === 229) {
        return;
    }

    event.preventDefault();
    void send();
};

const insertEmoji = (emoji: string) => {
    const el = textareaRef.value;
    const body = sendHttp.body;
    const start = el?.selectionStart ?? body.length;
    const end = el?.selectionEnd ?? body.length;

    sendHttp.body = body.slice(0, start) + emoji + body.slice(end);

    nextTick(() => {
        if (!el) {
            return;
        }

        const caret = start + emoji.length;
        el.focus();
        el.setSelectionRange(caret, caret);
        resizeTextarea();
    });

    notifyTyping(sendHttp.body);
};

const handleEmojiMenuCloseAutoFocus = (event: Event) => {
    event.preventDefault();
    textareaRef.value?.focus();
};

const firstError = (errors: Errors): string => {
    const value = Object.values(errors)[0];
    const message = Array.isArray(value) ? value[0] : value;

    return message ?? 'Your message could not be sent.';
};

const send = async () => {
    if (!canSend.value) {
        return;
    }

    const conversationId = props.conversationId;
    // Files pasted or dropped while the request is in flight are not part of
    // this message and must survive its success.
    const submittedIds = attachments.beginSubmit();
    errorMessage.value = null;
    stopTyping();

    try {
        await sendHttp.post(
            messages.store.url({ conversation: conversationId }),
            {
                headers: socketHeaders(),
                onSuccess: (message) => {
                    sendHttp.body = '';
                    sendHttp.clearErrors();
                    attachments.removeFiles(submittedIds);
                    errorMessage.value = null;
                    nextTick(resizeTextarea);
                    emit('sent', message);
                    focus();
                },
                onError: (errors) => {
                    errorMessage.value = firstError(errors);
                },
            },
        );
    } catch {
        // A conversation switch cancels the in-flight request on purpose.
        if (conversationId === props.conversationId) {
            toast.error('Your message could not be sent. Please try again.');
        }
    } finally {
        attachments.endSubmit(submittedIds);
    }
};

// Typing is stopped by useTypingBroadcast itself on conversation change.
watch(
    () => props.conversationId,
    () => {
        sendHttp.cancel();
        sendHttp.body = '';
        sendHttp.clearErrors();
        attachments.reset();
        errorMessage.value = null;
        nextTick(resizeTextarea);
    },
);

watch(
    () => props.replyTo?.id,
    (id) => {
        if (id) {
            focus();
        }
    },
);

defineExpose({ focus });
</script>

<template>
    <div
        class="relative"
        @dragenter="attachments.handleDragEnter"
        @dragover="attachments.handleDragOver"
        @dragleave="attachments.handleDragLeave"
        @drop="attachments.handleDrop"
    >
        <div
            class="relative overflow-hidden rounded-xl border border-border bg-background shadow-xs transition-[border-color,box-shadow] focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/20"
            :class="{
                'pointer-events-none opacity-60': disabled,
                'border-primary ring-[3px] ring-primary/20': isDragging,
            }"
        >
            <ComposerReplyBar
                v-if="replyTo"
                :reply-to="replyTo"
                @cancel="emit('cancel-reply')"
            />

            <ComposerAttachmentList
                v-if="pendingFiles.length > 0"
                :files="pendingFiles"
                :busy-ids="busyFileIds"
                @remove="attachments.removeFile"
            />

            <label :for="`message-input-${conversationId}`" class="sr-only">
                Message
            </label>
            <textarea
                :id="`message-input-${conversationId}`"
                ref="textareaRef"
                v-model="sendHttp.body"
                rows="1"
                :placeholder="placeholder"
                :disabled="disabled"
                :readonly="sendHttp.processing"
                :aria-invalid="errorMessage ? true : undefined"
                :enterkeyhint="isCoarsePointer ? 'enter' : 'send'"
                class="block max-h-52 min-h-11 w-full resize-none overflow-y-hidden bg-transparent px-3.5 pt-3 pb-1 text-sm leading-6 placeholder:text-muted-foreground focus:outline-none disabled:cursor-not-allowed"
                @input="handleInput"
                @keydown="handleKeydown"
                @paste="attachments.handlePaste"
            />

            <ComposerToolbar
                :disabled="disabled"
                :can-attach="pendingFiles.length < MAX_FILES"
                :has-content="hasContent"
                :can-send="canSend"
                :processing="sendHttp.processing"
                :coarse-pointer="isCoarsePointer"
                @attach="attachments.addFiles"
                @emoji="insertEmoji"
                @emoji-close-auto-focus="handleEmojiMenuCloseAutoFocus"
                @send="send"
            />

            <ComposerDropOverlay v-if="isDragging" />
        </div>

        <InputError :message="errorMessage ?? undefined" class="mt-1.5 px-1" />
    </div>
</template>
