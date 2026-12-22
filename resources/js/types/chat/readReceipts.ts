import type { UserLabel } from '@/types/users';

export interface ReaderMarker {
    name: string;
    marker: number;
}

export type DeliveryState = 'sent' | 'seen';

export interface OwnDelivery {
    messageId: number;
    state: DeliveryState;
}

export interface TimelineReceipts {
    anchors: Map<number, UserLabel[]>;
    delivery: OwnDelivery | null;
}
