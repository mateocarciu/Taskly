import type { CursorPagination } from '@/types';
import type { UserLabel } from '@/types/users';
import type { Ref } from 'vue';
import type { ChatMessage } from './models';

export type TimelineEntry =
    | { kind: 'divider'; key: string; label: string; date: string }
    | {
          kind: 'message';
          key: string;
          message: ChatMessage;
          grouped: boolean;
      }
    | {
          kind: 'receipts';
          key: string;
          readers: UserLabel[];
          sent: boolean;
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
    messages: Ref<ChatMessage[]>;
    hasMore: Ref<boolean>;
    prepend: (older: ChatMessage[]) => Promise<void>;
}

export interface UseMessageViewportOptions {
    conversationId: Ref<number>;
    messages: Ref<ChatMessage[]>;
    hasMore: Ref<boolean>;
    isLoaded: (messageId: number) => boolean;
    prepend: (older: ChatMessage[]) => void;
    scroller: Ref<HTMLElement | null>;
    content: Ref<HTMLElement | null>;
}
