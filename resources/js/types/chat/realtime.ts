import type { Ref } from 'vue';
import type { ChatMessage, ReactionGroup } from './models';
import type { PresenceChangedPayload } from './presence';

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
    /** Another participant read further, where read receipts are on. */
    onConversationRead?: (payload: ConversationReadPayload) => void;
}

/**
 * What happened to the conversation: a new message (`created`, the default for
 * older payloads), or an edit/deletion of an existing one.
 */
export type ConversationActivityKind = 'created' | 'updated' | 'deleted';

export interface ConversationActivityPayload {
    kind?: ConversationActivityKind;
    conversation_id: number;
    sender_id: number | null;
    latest_message: ChatMessage;
}

export interface ConversationRemovedPayload {
    conversation_id: number;
}

/**
 * A participant read a conversation: on the user channel, the current user from
 * another tab or device, or the peer of a direct message; on the conversation
 * channel, anyone, as a read receipt.
 */
export interface ConversationReadPayload {
    conversation_id: number;
    user_id: number;
    user_name: string;
    last_read_message_id: number;
}

/** What the `user.{id}` channel carries, by broadcast name. */
export interface UserChannelEvents {
    'conversation.updated': ConversationActivityPayload;
    'conversation.removed': ConversationRemovedPayload;
    'conversation.read': ConversationReadPayload;
    'presence.changed': PresenceChangedPayload;
}

export type UserChannelListeners = {
    [Event in keyof UserChannelEvents]?: (
        payload: UserChannelEvents[Event],
    ) => void;
};

export type UserChannel = ReturnType<NonNullable<Window['Echo']>['private']>;

export interface UserChannelSubscription {
    channel: UserChannel;
    subscribers: number;
    leaveTimer: ReturnType<typeof setTimeout> | null;
}

export interface PusherStateChange {
    previous: string;
    current: string;
}
