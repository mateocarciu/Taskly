import { show } from '@/routes/chat';
import { router } from '@inertiajs/vue3';
import { readonly, ref } from 'vue';

// Most conversations open in well under this; the skeleton only shows on a slow
// network, so a fast switch never flashes it.
const SKELETON_DELAY_MS = 300;

const conversationPath = new RegExp(
    `^${show.definition.url.replace('{conversation}', '(\\d+)')}$`,
);

const pendingConversationId = ref<number | null>(null);
const isSlow = ref(false);
let pendingVisitId: string | null = null;
let skeletonTimer: ReturnType<typeof setTimeout> | undefined;
let isListening = false;

const clear = () => {
    clearTimeout(skeletonTimer);
    pendingVisitId = null;
    pendingConversationId.value = null;
    isSlow.value = false;
};

// Listening once at module level, not per component: opening a conversation from
// the chat index swaps the page component, which would drop a component's
// listener before the visit finishes.
const listen = () => {
    if (isListening) return;
    isListening = true;

    router.on('start', ({ detail: { visit } }) => {
        const match = visit.url.pathname.match(conversationPath);

        if (
            !match ||
            visit.only.length > 0 ||
            visit.prefetch ||
            visit.url.pathname === window.location.pathname
        ) {
            return;
        }

        clear();
        pendingVisitId = visit.id;
        pendingConversationId.value = Number(match[1]);
        skeletonTimer = setTimeout(() => {
            isSlow.value = true;
        }, SKELETON_DELAY_MS);
    });

    router.on('finish', ({ detail: { visit } }) => {
        if (visit.id === pendingVisitId) clear();
    });
};

export function useConversationVisit() {
    listen();

    return {
        pendingConversationId: readonly(pendingConversationId),
        isSlow: readonly(isSlow),
    };
}
