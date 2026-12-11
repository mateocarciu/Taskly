import type { Typer } from '@/types/chat';
import { onBeforeUnmount, ref } from 'vue';

/** How long a typing signal stays valid without a refresh from the sender. */
const TYPING_EXPIRY_MS = 6000;

/**
 * Tracks who is currently typing in a conversation. Each typer expires on its own
 * unless the sender refreshes the signal (or explicitly stops typing).
 */
export function useTypingIndicator() {
    const typers = ref<Typer[]>([]);
    const timers = new Map<number, ReturnType<typeof setTimeout>>();

    const removeTyper = (userId: number) => {
        clearTimeout(timers.get(userId));
        timers.delete(userId);
        typers.value = typers.value.filter((typer) => typer.id !== userId);
    };

    const clearTypers = () => {
        timers.forEach((timer) => clearTimeout(timer));
        timers.clear();
        typers.value = [];
    };

    /** Socket handler for typing start/stop events. */
    const handleTyping = (user: Typer, isTyping: boolean) => {
        if (!isTyping) {
            removeTyper(user.id);

            return;
        }

        if (!typers.value.some((typer) => typer.id === user.id)) {
            typers.value = [...typers.value, { id: user.id, name: user.name }];
        }

        clearTimeout(timers.get(user.id));
        timers.set(
            user.id,
            setTimeout(() => removeTyper(user.id), TYPING_EXPIRY_MS),
        );
    };

    onBeforeUnmount(clearTypers);

    return { typers, handleTyping, clearTypers };
}
