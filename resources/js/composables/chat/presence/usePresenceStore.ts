import type {
    PresenceChangedPayload,
    PresencePush,
    PresenceSnapshot,
} from '@/types/chat';
import {
    computed,
    onScopeDispose,
    readonly,
    ref,
    shallowReactive,
    shallowRef,
    toValue,
    type MaybeRefOrGetter,
} from 'vue';

/*
 * Presence outlives the components showing it: the layout that keeps it fresh and the chat
 * views both remount on every Inertia visit, so the state is module-level.
 */
const onlineIds = shallowRef(new Set<number>());
const lastSeen = shallowRef(new Map<number, string>());
/** Set by a successful snapshot, fetched once the user holds the channel that makes them online. */
const isSelfOnline = ref(false);
const watchedSources = shallowReactive(
    new Map<symbol, MaybeRefOrGetter<number[]>>(),
);

const registeredIds = computed(() => {
    const ids = new Set<number>();

    watchedSources.forEach((source) => {
        toValue(source).forEach((id) => ids.add(id));
    });

    return [...ids];
});

/*
 * Snapshots and pushes share one sequence: a snapshot overrides only the pushes received
 * before it was requested, as one requested earlier may predate the change they announce.
 */
let sequence = 0;
const pushes = new Map<number, PresencePush>();

const setPresence = (
    online: Set<number>,
    seen: Map<number, string>,
    userId: number,
    { online: isOnline, lastSeenAt }: PresencePush,
) => {
    if (isOnline) {
        online.add(userId);
        seen.delete(userId);

        return;
    }

    online.delete(userId);

    if (lastSeenAt === null) seen.delete(userId);
    else seen.set(userId, lastSeenAt);
};

/** Call right before requesting a snapshot, and pass the result to applySnapshot. */
const beginSnapshot = (): number => ++sequence;

/**
 * Replaces the presence with the server's, which also drops whoever is no longer a
 * contact, except the news pushed after the snapshot was requested.
 */
const applySnapshot = (snapshot: PresenceSnapshot, requestedAt: number) => {
    const online = new Set(snapshot.online_user_ids);
    const seen = new Map(
        Object.entries(snapshot.last_seen).map(([id, at]) => [Number(id), at]),
    );

    pushes.forEach((push, userId) => {
        if (push.sequence > requestedAt) {
            setPresence(online, seen, userId, push);
        } else {
            pushes.delete(userId);
        }
    });

    onlineIds.value = online;
    lastSeen.value = seen;
};

const applyPush = ({
    user_id,
    online,
    last_seen_at,
}: PresenceChangedPayload) => {
    const push: PresencePush = {
        sequence: ++sequence,
        online,
        lastSeenAt: last_seen_at,
    };
    const nextOnline = new Set(onlineIds.value);
    const nextSeen = new Map(lastSeen.value);

    pushes.set(user_id, push);
    setPresence(nextOnline, nextSeen, user_id, push);
    onlineIds.value = nextOnline;
    lastSeen.value = nextSeen;
};

const setSelfOnline = (online: boolean) => {
    isSelfOnline.value = online;
};

const clear = () => {
    pushes.clear();
    onlineIds.value = new Set();
    lastSeen.value = new Map();
    isSelfOnline.value = false;
};

/** Who is online among the current user's contacts, and when the others were last active. */
export function usePresenceStore() {
    return {
        isSelfOnline: readonly(isSelfOnline),
        /** Users displayed with their last activity, as registered by useWatchedPresence. */
        registeredIds,
        isOnline: (userId: number): boolean => onlineIds.value.has(userId),
        /** Only for watched contacts who are offline, and active within the last week. */
        lastSeenAt: (userId: number): string | null =>
            lastSeen.value.get(userId) ?? null,
        beginSnapshot,
        applySnapshot,
        applyPush,
        setSelfOnline,
        clear,
    };
}

/**
 * Asks the presence snapshot for the last activity of these users while the calling
 * component is mounted. Who is online is always known: only users displayed with
 * "Active X ago" need watching.
 */
export function useWatchedPresence(userIds: MaybeRefOrGetter<number[]>) {
    const key = Symbol('watched-presence');

    watchedSources.set(key, userIds);
    onScopeDispose(() => {
        watchedSources.delete(key);
    });
}
