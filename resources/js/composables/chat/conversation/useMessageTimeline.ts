import {
    formatChatDayDivider,
    isSameCalendarDay,
} from '@/composables/useDateFormatter';
import type {
    ChatMessage,
    TimelineEntry,
    TimelineReceipts,
} from '@/types/chat';
import { computed, toValue, type MaybeRefOrGetter } from 'vue';

/** Consecutive messages from the same author within this window are grouped. */
const GROUPING_WINDOW_MS = 7 * 60 * 1000;

/** Whether `current` renders compactly under `previous` (same author, close in time). */
export function shouldGroupWith(
    previous: ChatMessage | undefined,
    current: ChatMessage,
): boolean {
    if (!previous) return false;
    if (previous.type === 'system' || current.type === 'system') return false;
    if (previous.deleted_at || current.reply_to) return false;
    if (!current.user || previous.user?.id !== current.user.id) return false;
    if (!isSameCalendarDay(previous.created_at, current.created_at)) {
        return false;
    }

    const gap =
        new Date(current.created_at).getTime() -
        new Date(previous.created_at).getTime();

    return gap >= 0 && gap <= GROUPING_WINDOW_MS;
}

/** The read receipts row under a message, if anyone read up to it or it awaits the peer. */
function receiptsEntry(
    message: ChatMessage,
    { anchors, delivery }: TimelineReceipts,
): TimelineEntry | null {
    const readers = anchors.get(message.id) ?? [];
    const sent =
        delivery?.messageId === message.id && delivery.state === 'sent';

    if (readers.length === 0 && !sent) return null;

    return {
        kind: 'receipts',
        key: `receipts-${message.id}`,
        readers,
        sent,
    };
}

/**
 * Turns chronologically ordered messages into timeline entries: a day divider before
 * the first message of each calendar day, messages flagged for grouping, and the read
 * receipts under the messages they belong to.
 */
export function useMessageTimeline(
    messages: MaybeRefOrGetter<ChatMessage[]>,
    receipts: MaybeRefOrGetter<TimelineReceipts>,
) {
    return computed<TimelineEntry[]>(() => {
        const list = toValue(messages);
        const currentReceipts = toValue(receipts);
        const entries: TimelineEntry[] = [];

        list.forEach((message, index) => {
            const previous = list[index - 1];

            if (
                !previous ||
                !isSameCalendarDay(previous.created_at, message.created_at)
            ) {
                entries.push({
                    kind: 'divider',
                    key: `divider-${message.id}`,
                    label: formatChatDayDivider(message.created_at),
                    date: message.created_at,
                });
            }

            entries.push({
                kind: 'message',
                key: `message-${message.id}`,
                message,
                grouped: shouldGroupWith(previous, message),
            });

            const receiptsRow = receiptsEntry(message, currentReceipts);
            if (receiptsRow) entries.push(receiptsRow);
        });

        return entries;
    });
}
