import type { CursorPagination } from '@/types';
import type { ChatConversation } from './models';

export interface DirectMessagePage {
    data: ChatConversation[];
    pagination: CursorPagination<string>;
}

export interface DirectUnreadTotal {
    unread_total: number;
}
