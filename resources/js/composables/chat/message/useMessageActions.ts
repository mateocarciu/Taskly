import {
    httpErrorStatus,
    isCancelledRequest,
    socketHeaders,
} from '@/composables/chat/useChatSocket';
import messages from '@/routes/conversations/messages';
import type {
    ChatMessage,
    ReactionGroup,
    UseMessageActionsOptions,
} from '@/types/chat';
import { useHttp } from '@inertiajs/vue3';
import { ref } from 'vue';
import { toast } from 'vue-sonner';

/**
 * Edit / delete / react requests for a single chat message, with the shared
 * error handling: non-422 failures are thrown and toasted here, a 404 means the
 * message is already gone, and in-flight requests guard against double submits.
 */
export function useMessageActions(options: UseMessageActionsOptions) {
    const routeParams = () => ({
        conversation: options.conversationId(),
        message: options.message().id,
    });

    const isEditing = ref(false);
    const showDeleteConfirm = ref(false);

    const editHttp = useHttp<{ body: string }, ChatMessage>({
        body: options.message().body,
    });
    const deleteHttp = useHttp({});
    const reactHttp = useHttp<
        { emoji: string },
        { reactions: ReactionGroup[] }
    >({ emoji: '' });

    const toggleReaction = async (emoji: string) => {
        // A second toggle while one is in flight would race the first.
        if (reactHttp.processing) return;

        reactHttp.emoji = emoji;

        try {
            await reactHttp.post(messages.react.url(routeParams()), {
                headers: socketHeaders(),
                onSuccess: (response) => {
                    if (response?.reactions) {
                        options.onReactionsUpdated(
                            options.message().id,
                            response.reactions,
                        );
                    }
                },
                onError: () => {
                    toast.error('Failed to update reaction');
                },
            });
        } catch (error) {
            if (isCancelledRequest(error)) return;

            toast.error(
                httpErrorStatus(error) === 404
                    ? 'This message no longer exists.'
                    : 'Failed to update reaction',
            );
        }
    };

    const startEditing = () => {
        editHttp.body = options.message().body;
        editHttp.clearErrors();
        isEditing.value = true;
    };

    const cancelEditing = () => {
        isEditing.value = false;
        editHttp.clearErrors();
    };

    const saveEdit = async () => {
        if (!editHttp.body.trim() || editHttp.processing) return;

        try {
            await editHttp.put(messages.update.url(routeParams()), {
                headers: socketHeaders(),
                onSuccess: (updated) => {
                    isEditing.value = false;
                    options.onUpdated(updated);
                },
                onError: (errors) => {
                    // Field errors render inline below the textarea.
                    if (!errors.body) {
                        toast.error('Failed to update message');
                    }
                },
            });
        } catch (error) {
            if (isCancelledRequest(error)) return;

            const status = httpErrorStatus(error);

            if (status === 404) {
                isEditing.value = false;
                toast.error('This message no longer exists.');

                return;
            }

            toast.error(
                status === 403
                    ? 'You can no longer edit this message.'
                    : 'Failed to update message',
            );
        }
    };

    const finishDelete = () => {
        showDeleteConfirm.value = false;
        options.onDeleted(options.message().id);
    };

    const confirmDelete = async () => {
        if (deleteHttp.processing) return;

        try {
            await deleteHttp.delete(messages.destroy.url(routeParams()), {
                headers: socketHeaders(),
                onSuccess: finishDelete,
                onError: () => {
                    toast.error('Failed to delete message');
                },
            });
        } catch (error) {
            if (isCancelledRequest(error)) return;

            // Already gone (deleted elsewhere): reflect that instead of failing.
            if (httpErrorStatus(error) === 404) {
                finishDelete();

                return;
            }

            toast.error('Failed to delete message');
        }
    };

    return {
        isEditing,
        showDeleteConfirm,
        editHttp,
        deleteHttp,
        toggleReaction,
        startEditing,
        cancelEditing,
        saveEdit,
        confirmDelete,
    };
}
