import type { CursorPagination } from '@/types';

export type ChatParticipantRole = 'admin' | 'member';

export interface ChatUser {
    id: number;
    name: string;
    email?: string;
    team_id?: number | null;
    role?: ChatParticipantRole;
}

export interface ChatParticipant {
    id: number;
    name: string;
    role: ChatParticipantRole;
}

export interface ChatParticipantPage {
    data: ChatParticipant[];
    pagination: CursorPagination<string>;
}

export interface ChatAttachment {
    id: string;
    filename: string;
    mime_type: string;
    size: number;
    url: string;
}

export interface ReactionGroup {
    emoji: string;
    count: number;
    users: ChatUser[];
}

export interface ReplyReference {
    id: number;
    body: string | null;
    deleted: boolean;
    has_attachments: boolean;
    user: {
        id: number;
        name: string;
    } | null;
}

export interface ChatMessage {
    id: number;
    conversation_id: number;
    parent_id: number | null;
    body: string;
    type: 'text' | 'system' | 'file';
    edited_at: string | null;
    created_at: string;
    deleted_at: string | null;
    user: ChatUser | null;
    attachments?: ChatAttachment[];
    reactions?: ReactionGroup[];
    reply_to?: ReplyReference | null;
}

export interface ChatReadMarker {
    user_id: number;
    name: string;
    last_read_message_id: number;
}

export interface ChatConversation {
    id: number;
    type: 'channel' | 'direct' | 'group';
    name: string | null;
    description: string | null;
    is_private: boolean;
    team_id: number | null;
    created_by: number | null;
    created_at: string;
    last_activity_at: string | null;
    team?: {
        id: number;
        name: string;
    } | null;
    participant_preview: Pick<ChatUser, 'id' | 'name'>[];
    participant_count: number;
    role: ChatParticipantRole | null;
    latest_message?: ChatMessage | null;
    unread_count?: number;
    is_muted?: boolean;
    last_read_message_id?: number | null;
    /** Only on sidebar rows of direct messages: how far the other participant read. */
    peer_last_read_message_id?: number | null;
    /** Only on the conversation page, and only where read receipts are on. */
    read_markers?: ChatReadMarker[];
}

export interface TeamChannelGroup {
    team: {
        id: number;
        name: string;
    };
    channels: ChatConversation[];
}
