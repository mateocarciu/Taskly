import type { CursorPagination } from '@/types';
import type { UserLabel } from '@/types/users';
import type { ChatConversation } from './models';
import type { DeliveryState } from './readReceipts';

export interface DirectMessagePage {
    data: ChatConversation[];
    pagination: CursorPagination<string>;
}

export interface DirectUnreadTotal {
    unread_total: number;
}

/** Whether the peer of a direct message read the current user's latest message. */
export interface SidebarDelivery {
    peer: UserLabel;
    state: DeliveryState;
}
