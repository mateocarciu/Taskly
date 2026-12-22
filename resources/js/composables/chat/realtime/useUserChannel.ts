import type {
    UserChannelEvents,
    UserChannelListeners,
    UserChannelSubscription,
} from '@/types/chat';
import { onMounted, onUnmounted, watch, type Ref } from 'vue';

/*
 * The `user.{id}` channel is shared by the app-wide presence sync, which holds it to
 * keep the user online (the server watches it on Reverb), and every mounted chat
 * sidebar. It is ref-counted so page navigations (which unmount and remount the
 * sidebar) keep the subscription alive instead of leaving and rejoining it, which
 * would drop events in between and report a departure to the server, and so one
 * holder leaving never cuts the others off.
 */
const subscriptions = new Map<number, UserChannelSubscription>();

const acquire = (
    echo: NonNullable<Window['Echo']>,
    userId: number,
): UserChannelSubscription => {
    const existing = subscriptions.get(userId);

    if (existing) {
        if (existing.leaveTimer !== null) {
            clearTimeout(existing.leaveTimer);
            existing.leaveTimer = null;
        }

        return existing;
    }

    const subscription: UserChannelSubscription = {
        channel: echo.private(`user.${userId}`),
        subscribers: 0,
        leaveTimer: null,
    };
    subscriptions.set(userId, subscription);

    return subscription;
};

const release = (userId: number, subscription: UserChannelSubscription) => {
    subscription.subscribers -= 1;

    if (subscription.subscribers > 0) return;

    // Deferred so a holder remounted by the same navigation reuses the channel.
    subscription.leaveTimer = setTimeout(() => {
        subscription.leaveTimer = null;

        if (
            subscription.subscribers === 0 &&
            subscriptions.get(userId) === subscription
        ) {
            subscriptions.delete(userId);
            window.Echo?.leave(`user.${userId}`);
        }
    }, 0);
};

/**
 * Listens to the user's private channel until the returned function is called.
 * Returns null when there is no socket.
 */
export function subscribeToUserChannel(
    userId: number,
    listeners: UserChannelListeners,
): (() => void) | null {
    if (typeof window === 'undefined' || !window.Echo) return null;

    const subscription = acquire(window.Echo, userId);
    subscription.subscribers += 1;

    // Dedicated functions per subscription, so unsubscribing removes only these
    // listeners even when another holder passed the same ones.
    const bindings = (
        Object.keys(listeners) as (keyof UserChannelEvents)[]
    ).map((event) => {
        const listener: ((payload: never) => void) | undefined =
            listeners[event];

        return {
            event: `.${event}`,
            callback: (payload: never) => listener?.(payload),
        };
    });

    bindings.forEach(({ event, callback }) => {
        subscription.channel.listen(event, callback);
    });

    let isSubscribed = true;

    return () => {
        if (!isSubscribed) return;
        isSubscribed = false;

        bindings.forEach(({ event, callback }) => {
            subscription.channel.stopListening(event, callback);
        });
        release(userId, subscription);
    };
}

/** Listens to the user's private channel while the calling component is mounted. */
export function useUserChannel(
    userId: Ref<number | undefined>,
    listeners: UserChannelListeners,
) {
    let unsubscribe: (() => void) | null = null;

    const subscribe = (id: number | undefined) => {
        unsubscribe?.();
        unsubscribe = id ? subscribeToUserChannel(id, listeners) : null;
    };

    watch(userId, (nextId, previousId) => {
        if (nextId !== previousId) subscribe(nextId);
    });

    onMounted(() => {
        subscribe(userId.value);
    });

    onUnmounted(() => {
        unsubscribe?.();
        unsubscribe = null;
    });
}
