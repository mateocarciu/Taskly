import type { ChatMessage, ReactionGroup } from './models';

export interface UseMessageActionsOptions {
    message: () => ChatMessage;
    conversationId: () => number;
    onUpdated: (message: ChatMessage) => void;
    onDeleted: (messageId: number) => void;
    onReactionsUpdated: (messageId: number, reactions: ReactionGroup[]) => void;
}

export interface MessageBodySegment {
    type: 'text' | 'link' | 'code' | 'bold' | 'italic';
    content: string;
    href?: string;
}
