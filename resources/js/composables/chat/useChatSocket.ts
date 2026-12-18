import type {
    ChatMessage,
    ConversationReadPayload,
    ConversationSocketHandlers,
    PusherStateChange,
    ReactionGroup,
} from '@/types/chat';
import { onMounted, onUnmounted, watch, type Ref } from 'vue';

export function socketHeaders(): Record<string, string> {
    const socketId =
        typeof window !== 'undefined' ? window.Echo?.socketId() : undefined;

    return socketId ? { 'X-Socket-ID': socketId } : {};
}

/**
 * HTTP status of an error thrown by `useHttp` for a non-422 response
 * (Inertia's `HttpResponseError`), or null for network/cancel/other errors.
 */
export function httpErrorStatus(error: unknown): number | null {
    if (!(error instanceof Error) || !('response' in error)) {
        return null;
    }

    const { response } = error as { response?: { status?: unknown } };

    return typeof response?.status === 'number' ? response.status : null;
}

/**
 * The seconds a non-422 response thrown by `useHttp` asked to wait before retrying
 * (`Retry-After`, as a throttled request carries), or null when it set none.
 */
export function httpErrorRetryAfter(error: unknown): number | null {
    if (!(error instanceof Error) || !('response' in error)) {
        return null;
    }

    const { response } = error as {
        response?: { headers?: Record<string, string> };
    };
    const seconds = Number(response?.headers?.['retry-after'] ?? Number.NaN);

    return Number.isFinite(seconds) && seconds >= 0 ? seconds : null;
}

/**
 * Whether `useHttp` rejected because the request was cancelled on purpose.
 */
export function isCancelledRequest(error: unknown): boolean {
    return (
        error instanceof Error &&
        (error.name === 'HttpCancelledError' || error.name === 'AbortError')
    );
}

export function useConversationSocket(
    conversationId: Ref<number>,
    handlers: ConversationSocketHandlers,
) {
    let activeChannelId: number | null = null;

    const leaveChannel = () => {
        if (
            activeChannelId !== null &&
            typeof window !== 'undefined' &&
            window.Echo
        ) {
            window.Echo.leave(`conversation.${activeChannelId}`);
            activeChannelId = null;
        }
    };

    const joinChannel = (id: number) => {
        if (typeof window === 'undefined' || !window.Echo) return;

        leaveChannel();
        activeChannelId = id;

        window.Echo.private(`conversation.${id}`)
            .listen('.message.sent', (message: ChatMessage) => {
                handlers.onMessageSent(message);
            })
            .listen('.message.updated', (updated: ChatMessage) => {
                handlers.onMessageUpdated(updated);
            })
            .listen('.message.deleted', (data: { message_id: number }) => {
                handlers.onMessageDeleted(data.message_id);
            })
            .listen(
                '.reaction.toggled',
                (data: { message_id: number; reactions: ReactionGroup[] }) => {
                    handlers.onReactionToggled(data.message_id, data.reactions);
                },
            )
            .listen(
                '.user.typing',
                (data: {
                    user: { id: number; name: string };
                    is_typing: boolean;
                }) => {
                    if (data.user.id === handlers.currentUserId.value) return;
                    handlers.onUserTyping(data.user, data.is_typing);
                },
            )
            .listen(
                '.conversation.read',
                (payload: ConversationReadPayload) => {
                    handlers.onConversationRead?.(payload);
                },
            );
    };

    watch(conversationId, (nextId) => {
        joinChannel(nextId);
    });

    onMounted(() => {
        joinChannel(conversationId.value);
    });

    onUnmounted(() => {
        leaveChannel();
    });

    useSocketReconnect(() => {
        handlers.onReconnected?.();
    });
}

const reconnectListeners = new Set<() => void>();
/** Whether the socket has been seen connected at least once (first connect is not a reconnect). */
let hasConnectedBefore = false;
let unbindConnectionWatcher: (() => void) | null = null;

const pusherConnection = () =>
    typeof window !== 'undefined'
        ? window.Echo?.connector?.pusher?.connection
        : undefined;

const handleStateChange = ({ previous, current }: PusherStateChange) => {
    if (current !== 'connected' || previous === 'connected') return;

    if (!hasConnectedBefore) {
        hasConnectedBefore = true;

        return;
    }

    reconnectListeners.forEach((listener) => listener());
};

const watchConnection = () => {
    if (unbindConnectionWatcher) return;

    const connection = pusherConnection();
    if (!connection) return;

    if (connection.state === 'connected') hasConnectedBefore = true;

    connection.bind('state_change', handleStateChange);
    unbindConnectionWatcher = () => {
        connection.unbind('state_change', handleStateChange);
    };
};

/**
 * Run `callback` whenever the realtime connection comes back after a drop, so the
 * caller can catch up on events broadcast while it was offline. The very first
 * connection of the page is not reported.
 */
export function useSocketReconnect(callback: () => void) {
    const listener = () => callback();

    onMounted(() => {
        reconnectListeners.add(listener);
        watchConnection();
    });

    onUnmounted(() => {
        reconnectListeners.delete(listener);

        if (reconnectListeners.size === 0) {
            unbindConnectionWatcher?.();
            unbindConnectionWatcher = null;
        }
    });
}
