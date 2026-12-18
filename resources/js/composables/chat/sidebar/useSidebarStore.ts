import { useSocketReconnect } from '@/composables/chat/useChatSocket';
import { ensureMinimumDelay } from '@/lib/utils';
import {
    channels as channelsRoute,
    direct as directRoute,
    show as showRoute,
} from '@/routes/conversations';
import { unread as directUnreadRoute } from '@/routes/conversations/direct';
import type {
    ChatConversation,
    DirectMessagePage,
    DirectUnreadTotal,
    TeamChannelGroup,
} from '@/types/chat';
import { useHttp } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import { onMounted, onUnmounted, ref, type Ref } from 'vue';
import { toast } from 'vue-sonner';

/*
 * The sidebar lists live outside the chat pages: Inertia remounts the page on every
 * chat visit, and resending every conversation each time does not scale. They load
 * once, follow realtime activity, and refresh only when they may have missed some.
 */
const directMessages = ref<ChatConversation[]>([]);
const channelGroups = ref<TeamChannelGroup[]>([]);
const hasMoreDirect = ref(false);
const unloadedDirectUnread = ref(0);
const isLoaded = ref(false);
const isLoadingMore = ref(false);

let ownerId: number | null = null;
let nextCursor: string | null = null;
/** Bumped by every refresh and reset, so responses of an older load are dropped. */
let generation = 0;
const pendingConversations = new Set<number>();

// One client per resource: their requests can overlap.
const directHttp = useHttp<Record<string, never>, DirectMessagePage>({});
const channelsHttp = useHttp<Record<string, never>, TeamChannelGroup[]>({});
const conversationHttp = useHttp<Record<string, never>, ChatConversation>({});
const directUnreadHttp = useHttp<Record<string, never>, DirectUnreadTotal>({});

const activityTime = (conversation: ChatConversation): number =>
    Date.parse(conversation.last_activity_at ?? conversation.created_at);

/** The server order: latest activity first, then the newest conversation. */
const isMoreRecent = (a: ChatConversation, b: ChatConversation): boolean => {
    const difference = activityTime(a) - activityTime(b);

    return difference !== 0 ? difference > 0 : a.id > b.id;
};

/** Muted conversations keep their unread count to their own row. */
const sectionUnread = (conversations: ChatConversation[]): number =>
    conversations.reduce(
        (total, conversation) =>
            conversation.is_muted
                ? total
                : total + (conversation.unread_count ?? 0),
        0,
    );

const findConversation = (id: number): ChatConversation | undefined =>
    directMessages.value.find((conversation) => conversation.id === id) ??
    channelGroups.value
        .flatMap((group) => group.channels)
        .find((conversation) => conversation.id === id);

/**
 * A server snapshot of a row already loaded. A read pushed while its request was in
 * flight is newer than the snapshot, and read markers only move forward: the row keeps
 * the further of both, and its badge clears once the current user read everything.
 */
const withLatestReads = (
    fresh: ChatConversation,
    previous: ChatConversation | undefined,
): ChatConversation => {
    if (!previous) return fresh;

    const ownMarker = Math.max(
        fresh.last_read_message_id ?? 0,
        previous.last_read_message_id ?? 0,
    );
    const merged: ChatConversation = {
        ...fresh,
        last_read_message_id: ownMarker || null,
    };

    if (ownMarker >= (fresh.latest_message?.id ?? 0)) merged.unread_count = 0;

    if (fresh.peer_last_read_message_id !== undefined) {
        merged.peer_last_read_message_id =
            Math.max(
                fresh.peer_last_read_message_id ?? 0,
                previous.peer_last_read_message_id ?? 0,
            ) || null;
    }

    return merged;
};

/**
 * Puts a direct message or group where the server would. One older than every loaded
 * row is left for a later page, unless the list is complete.
 */
const insertDirect = (conversation: ChatConversation) => {
    const others = directMessages.value.filter(
        (loaded) => loaded.id !== conversation.id,
    );
    const index = others.findIndex((loaded) =>
        isMoreRecent(conversation, loaded),
    );

    if (index === -1) {
        if (hasMoreDirect.value) return;
        others.push(conversation);
    } else {
        others.splice(index, 0, conversation);
    }

    directMessages.value = others;
};

/**
 * Re-reads the server total for when the direct messages past the loaded pages may
 * have changed unseen. Loaded rows follow realtime activity, so the rest is the total
 * minus what they already count.
 */
const syncUnloadedDirectUnread = async (): Promise<void> => {
    const request = generation;

    try {
        const { unread_total } = await directUnreadHttp.get(
            directUnreadRoute.url(),
        );
        if (request !== generation) return;

        unloadedDirectUnread.value = hasMoreDirect.value
            ? Math.max(0, unread_total - sectionUnread(directMessages.value))
            : 0;
    } catch {
        // The section badge keeps its previous count.
    }
};

const fetchChannels = async (): Promise<void> => {
    const request = generation;
    const groups = await channelsHttp.get(channelsRoute.url());
    if (request !== generation) return;

    channelGroups.value = groups.map((group) => ({
        ...group,
        channels: group.channels.map((channel) =>
            withLatestReads(channel, findConversation(channel.id)),
        ),
    }));
};

/** Reloads the first page of direct messages and every channel. */
const refresh = async (): Promise<void> => {
    const request = ++generation;
    const startedAt = Date.now();
    const isFirstLoad = !isLoaded.value;
    isLoadingMore.value = false;

    try {
        const [page] = await Promise.all([
            directHttp.get(directRoute.url()),
            fetchChannels(),
        ]);
        if (request !== generation) return;

        directMessages.value = page.data.map((conversation) =>
            withLatestReads(conversation, findConversation(conversation.id)),
        );
        hasMoreDirect.value = page.pagination.has_more;
        nextCursor = page.pagination.next_cursor;
        unloadedDirectUnread.value = 0;
        if (hasMoreDirect.value) void syncUnloadedDirectUnread();
    } catch {
        if (request !== generation) return;

        toast.error('Unable to load your conversations.');
    } finally {
        if (isFirstLoad) await ensureMinimumDelay(startedAt);
        if (request === generation) isLoaded.value = true;
    }
};

const loadMoreDirect = async (): Promise<void> => {
    if (!hasMoreDirect.value || isLoadingMore.value || !nextCursor) return;

    const request = generation;
    isLoadingMore.value = true;

    try {
        const page = await directHttp.get(
            directRoute.url({ query: { cursor: nextCursor } }),
        );
        if (request !== generation) return;

        // A conversation that moved up while this page loaded is already listed.
        const loadedIds = new Set(directMessages.value.map((c) => c.id));
        const added = page.data.filter(
            (conversation) => !loadedIds.has(conversation.id),
        );
        directMessages.value = [...directMessages.value, ...added];
        hasMoreDirect.value = page.pagination.has_more;
        nextCursor = page.pagination.next_cursor;
        unloadedDirectUnread.value = hasMoreDirect.value
            ? Math.max(0, unloadedDirectUnread.value - sectionUnread(added))
            : 0;
    } catch {
        if (request === generation) {
            toast.error('Unable to load more conversations.');
        }
    } finally {
        if (request === generation) isLoadingMore.value = false;
    }
};

/**
 * Adds a conversation the sidebar has not loaded: a new one, one the user was just
 * added to, or one whose new message arrived before its page was loaded.
 */
const ensureConversation = async (id: number): Promise<void> => {
    if (findConversation(id) || pendingConversations.has(id)) return;

    pendingConversations.add(id);

    try {
        const conversation = await conversationHttp.get(showRoute.url(id));

        if (conversation.type === 'channel') {
            await fetchChannels();
        } else {
            // A refresh may have loaded the row while this request was in flight.
            insertDirect(
                withLatestReads(
                    conversation,
                    findConversation(conversation.id),
                ),
            );
            void syncUnloadedDirectUnread();
        }
    } catch {
        // Not a participant (any more): nothing to show.
    } finally {
        pendingConversations.delete(id);
    }
};

/** Re-reads a loaded conversation in place, e.g. after its members changed. */
const refreshConversation = async (id: number): Promise<void> => {
    try {
        const fresh = await conversationHttp.get(showRoute.url(id));
        const replace = (list: ChatConversation[]) =>
            list.map((conversation) =>
                conversation.id === id
                    ? withLatestReads(fresh, conversation)
                    : conversation,
            );

        directMessages.value = replace(directMessages.value);
        channelGroups.value = channelGroups.value.map((group) => ({
            ...group,
            channels: replace(group.channels),
        }));
    } catch {
        // The row keeps its previous details.
    }
};

const removeConversation = (id: number) => {
    if (!findConversation(id)) void syncUnloadedDirectUnread();

    directMessages.value = directMessages.value.filter((c) => c.id !== id);
    channelGroups.value = channelGroups.value.map((group) => ({
        ...group,
        channels: group.channels.filter((c) => c.id !== id),
    }));
};

const reset = () => {
    generation++;
    directMessages.value = [];
    channelGroups.value = [];
    hasMoreDirect.value = false;
    unloadedDirectUnread.value = 0;
    isLoaded.value = false;
    isLoadingMore.value = false;
    nextCursor = null;
};

/** The sidebar lists and what changes them, shared by every chat component. */
export function useSidebarStore() {
    return {
        directMessages,
        channelGroups,
        hasMoreDirect,
        unloadedDirectUnread,
        isLoaded,
        isLoadingMore,
        sectionUnread,
        findConversation,
        loadMoreDirect,
        ensureConversation,
        refreshConversation,
        removeConversation,
        syncUnloadedDirectUnread,
        /** Moves a direct message or group to where its activity now puts it. */
        repositionDirect: (id: number) => {
            const conversation = findConversation(id);
            if (conversation && conversation.type !== 'channel') {
                insertDirect(conversation);
            }
        },
    };
}

let mountedSidebars = 0;
/** Nothing is loaded yet, or the sidebar was gone while activity may have happened. */
let isStale = true;

/**
 * Loads the lists for the mounted sidebar when they are missing or stale: on the
 * first chat visit, when coming back to the chat, for another user, after a socket
 * reconnect and after a back/forward cache restore.
 */
export function useSidebarSync(userId: Ref<number | undefined>) {
    onMounted(() => {
        mountedSidebars++;

        if ((userId.value ?? null) !== ownerId) {
            reset();
            ownerId = userId.value ?? null;
            isStale = true;
        }

        if (isStale) {
            isStale = false;
            void refresh();
        }
    });

    onUnmounted(() => {
        mountedSidebars--;

        // Deferred: the next chat page mounts its sidebar in the same visit, and its
        // user channel subscription never dropped, so nothing was missed.
        setTimeout(() => {
            if (mountedSidebars === 0) isStale = true;
        }, 0);
    });

    useSocketReconnect(() => void refresh());

    useEventListener(window, 'pageshow', (event: PageTransitionEvent) => {
        if (event.persisted) void refresh();
    });
}
