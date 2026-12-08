import type { Ref } from 'vue';
import type { ChatMessage, ReactionGroup } from './models';

export interface ConversationSocketHandlers {
    currentUserId: Ref<number | undefined>;
    onMessageSent: (message: ChatMessage) => void;
    onMessageUpdated: (message: ChatMessage) => void;
    onMessageDeleted: (messageId: number) => void;
    onReactionToggled: (messageId: number, reactions: ReactionGroup[]) => void;
    onUserTyping: (
        user: { id: number; name: string },
        isTyping: boolean,
    ) => void;
    /** Called when the socket reconnects after a drop (events may have been missed). */
    onReconnected?: () => void;
}

/**
 * What happened to the conversation: a new message (`created`, the default for
 * older payloads), or an edit/deletion of an existing one.
 */
export type ConversationActivityKind = 'created' | 'updated' | 'deleted';

export interface ConversationActivityPayload {
    kind?: ConversationActivityKind;
    conversation_id: number;
    sender_id: number;
    latest_message: ChatMessage;
}

export type ActivityListener = (payload: ConversationActivityPayload) => void;

export type UserChannel = ReturnType<Window['Echo']['private']>;

export interface UserChannelSubscription {
    channel: UserChannel;
    subscribers: number;
    leaveTimer: ReturnType<typeof setTimeout> | null;
}

export interface PusherStateChange {
    previous: string;
    current: string;
}
