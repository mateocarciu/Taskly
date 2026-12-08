import type { Ref } from 'vue';
import type { ChatMessage, CursorPagination } from './models';

/** One row of the message stream: a day separator or a message. */
export type TimelineEntry =
    | { kind: 'divider'; key: string; label: string; date: string }
    | {
          kind: 'message';
          key: string;
          message: ChatMessage;
          grouped: boolean;
      };

export interface Typer {
    id: number;
    name: string;
}

export interface MessagePage {
    data: ChatMessage[];
    pagination: CursorPagination;
}

export interface UseOlderMessagesOptions {
    conversationId: Ref<number>;
    /** Loaded messages, oldest first. */
    messages: Ref<ChatMessage[]>;
    hasMore: Ref<boolean>;
    /** Prepends an older page to the list (keeping the scroll position). */
    prepend: (older: ChatMessage[]) => Promise<void>;
}

export interface UseMessageViewportOptions {
    conversationId: Ref<number>;
    /** Loaded messages, oldest first. */
    messages: Ref<ChatMessage[]>;
    hasMore: Ref<boolean>;
    isLoaded: (messageId: number) => boolean;
    /** Prepends an older page to the loaded messages. */
    prepend: (older: ChatMessage[]) => void;
    scroller: Ref<HTMLElement | null>;
    content: Ref<HTMLElement | null>;
}
