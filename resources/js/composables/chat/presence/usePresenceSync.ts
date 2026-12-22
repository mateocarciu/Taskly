import { usePresenceStore } from '@/composables/chat/presence/usePresenceStore';
import { subscribeToUserChannel } from '@/composables/chat/realtime/useUserChannel';
import { useSidebarStore } from '@/composables/chat/sidebar/useSidebarStore';
import {
    httpErrorRetryAfter,
    httpErrorStatus,
    useSocketReconnect,
} from '@/composables/chat/useChatSocket';
import { snapshot as snapshotRoute } from '@/routes/presence';
import type {
    ConversationActivityPayload,
    PresenceChangedPayload,
    PresenceSnapshot,
    PresenceSnapshotPayload,
} from '@/types/chat';
import { useHttp, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

/** Lets the components of a new view register their users before the snapshot they trigger. */
const WATCH_DEBOUNCE_MS = 500;
/** The server refuses more (PresenceSnapshotRequest). */
const MAX_WATCHED_IDS = 100;
/** A failed snapshot is retried after this delay, doubled on each failure up to the maximum. */
const RETRY_BASE_MS = 2_000;
const RETRY_MAX_MS = 60_000;

const store = usePresenceStore();
const { directMessages } = useSidebarStore();
const http = useHttp<PresenceSnapshotPayload, PresenceSnapshot>({
    user_ids: [],
});

const currentUserId = ref<number | null>(null);
let mountedLayouts = 0;
let isFetching = false;
/** Something changed on the server while a snapshot was in flight: fetch one more after it. */
let isDirty = false;
let unsubscribeUserChannel: (() => void) | null = null;
/** The ids sent with the latest successful snapshot, and with the one in flight. */
let fetchedIds = new Set<number>();
let inFlightIds = new Set<number>();
/** The presence shown comes from a snapshot, kept up to date by the pushes since. */
let hasSnapshot = false;
let retryTimer: ReturnType<typeof setTimeout> | null = null;
let failedAttempts = 0;

const isStarted = () => unsubscribeUserChannel !== null;

/** The users displayed with their last activity. */
const shownIds = computed(() =>
    store.registeredIds.value.slice(0, MAX_WATCHED_IDS),
);

/**
 * The users shown first, then the direct message partners the sidebar loaded, so that
 * the next conversation opened already has its partner's last activity.
 */
const watchedIds = computed(() => {
    const ids = new Set(shownIds.value);

    directMessages.value.forEach((conversation) => {
        if (conversation.type !== 'direct') return;

        conversation.participant_preview.forEach(({ id }) => {
            if (id !== currentUserId.value) ids.add(id);
        });
    });

    return [...ids].slice(0, MAX_WATCHED_IDS);
});

/** Online users are always in the snapshot: only offline ones need their id sent. */
const isCovered = (id: number): boolean =>
    fetchedIds.has(id) || inFlightIds.has(id) || store.isOnline(id);

const cancelRetry = () => {
    if (retryTimer !== null) clearTimeout(retryTimer);
    retryTimer = null;
};

// Nothing else fetches a snapshot until the next reconnect, membership change or newly
// shown user, so a failed one would leave the presence empty or stale until then.
const scheduleRetry = (retryAfterSeconds: number | null) => {
    const backoff = Math.min(RETRY_BASE_MS * 2 ** failedAttempts, RETRY_MAX_MS);
    failedAttempts++;

    retryTimer = setTimeout(
        () => {
            retryTimer = null;

            if (isStarted()) void fetchSnapshot();
        },
        retryAfterSeconds === null ? backoff : retryAfterSeconds * 1000,
    );
};

const fetchSnapshot = async (): Promise<void> => {
    if (isFetching) {
        isDirty = true;

        return;
    }

    cancelRetry();
    isFetching = true;
    const userId = currentUserId.value;
    const ids = watchedIds.value;
    const requestedAt = store.beginSnapshot();
    inFlightIds = new Set(ids);
    http.user_ids = ids;

    try {
        const snapshot = await http.post(snapshotRoute.url());

        // Another account signed in on this tab meanwhile: these are not its contacts.
        if (userId !== currentUserId.value) return;

        store.applySnapshot(snapshot, requestedAt);
        store.setSelfOnline(true);
        fetchedIds = inFlightIds;
        hasSnapshot = true;
        failedAttempts = 0;
    } catch (error) {
        const status = httpErrorStatus(error);

        // A throttled request follows others that already brought the presence up to
        // date, unless this tab never had a snapshot: the limit is per user, not per tab.
        if (status === 429 && hasSnapshot) return;

        // Otherwise it can no longer be trusted: the pushes missed meanwhile would leave
        // contacts online long after they left.
        if (status !== 429) {
            store.clear();
            fetchedIds = new Set();
            hasSnapshot = false;
        }

        if (isStarted()) scheduleRetry(httpErrorRetryAfter(error));
    } finally {
        isFetching = false;
        inFlightIds = new Set();

        if (isDirty) {
            isDirty = false;
            void fetchSnapshot();
        }
    }
};

const fetchSoon = useDebounceFn(() => {
    if (isStarted() && shownIds.value.some((id) => !isCovered(id))) {
        void fetchSnapshot();
    }
}, WATCH_DEBOUNCE_MS);

// Only users shown on screen are worth a snapshot of their own: the sidebar's partners
// ride along with the next one.
watch(shownIds, (ids) => {
    if (isStarted() && ids.some((id) => !isCovered(id))) void fetchSoon();
});

const onPresenceChanged = (payload: PresenceChangedPayload) => {
    // The user's own arrival (PresenceService::recordArrival): the changes before it were
    // pushed to no one, so the snapshot fetched on start may have missed them.
    if (payload.user_id === currentUserId.value) {
        void fetchSnapshot();

        return;
    }

    store.applyPush(payload);
};

// System messages announce who joined or left a conversation: contacts may have changed,
// and a former contact's presence is no longer pushed.
const onConversationUpdated = ({
    kind = 'created',
    latest_message,
}: ConversationActivityPayload) => {
    if (kind === 'created' && latest_message.type === 'system') {
        void fetchSnapshot();
    }
};

const start = (userId: number) => {
    if (isStarted()) return;

    // Holding the user channel is what makes the user online, for the server
    // (PresenceService): Reverb tells it when the channel opens and closes.
    unsubscribeUserChannel = subscribeToUserChannel(userId, {
        'presence.changed': onPresenceChanged,
        'conversation.updated': onConversationUpdated,
        // The server decides whether the other participants are still contacts:
        // they may share another conversation with the user.
        'conversation.removed': () => void fetchSnapshot(),
    });

    if (isStarted()) void fetchSnapshot();
};

const stop = () => {
    if (!isStarted()) return;

    // A snapshot still in flight must not be followed by another for a page that let
    // the presence go.
    isDirty = false;
    cancelRetry();
    failedAttempts = 0;
    unsubscribeUserChannel?.();
    unsubscribeUserChannel = null;
};

/**
 * Keeps the current user online while an app page is open, by holding their user
 * channel, and their contacts' presence fresh: a snapshot on start, once the server
 * recorded the user's arrival, after a socket reconnect, when a conversation's members
 * change and when new users are shown, retried until one succeeds, and the arrivals
 * and departures pushed on the user channel in between.
 * Idempotent, so the layout can call it on every visit.
 */
export function usePresenceSync() {
    const page = usePage();

    onMounted(() => {
        mountedLayouts++;
        const userId = page.props.auth.user?.id ?? null;

        if (userId !== currentUserId.value) {
            stop();
            store.clear();
            fetchedIds = new Set();
            hasSnapshot = false;
            currentUserId.value = userId;
        }

        if (userId !== null) start(userId);
    });

    onUnmounted(() => {
        mountedLayouts--;

        // Deferred: the next page mounts its layout in the same visit.
        setTimeout(() => {
            if (mountedLayouts === 0) stop();
        }, 0);
    });

    useSocketReconnect(() => {
        if (isStarted()) void fetchSnapshot();
    });
}
