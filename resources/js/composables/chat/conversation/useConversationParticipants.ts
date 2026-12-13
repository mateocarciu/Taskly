import { index as participantsIndex } from '@/routes/conversations/participants';
import type { ChatParticipant, ChatParticipantPage } from '@/types/chat';
import { useHttp } from '@inertiajs/vue3';
import { ref, toValue, watch, type MaybeRefOrGetter } from 'vue';
import { toast } from 'vue-sonner';

/**
 * The members of a conversation, admins first, one page at a time. Nothing loads
 * until `load()` is called, so a conversation never ships its whole member list.
 */
export function useConversationParticipants(
    conversationId: MaybeRefOrGetter<number>,
) {
    const http = useHttp<Record<string, never>, ChatParticipantPage>({});

    const participants = ref<ChatParticipant[]>([]);
    const hasMore = ref(false);
    const isLoading = ref(false);
    const hasLoaded = ref(false);

    let nextCursor: string | null = null;
    let latestRequest = 0;

    const fetchPage = async (cursor: string | null) => {
        const request = ++latestRequest;
        isLoading.value = true;

        try {
            const page = await http.get(
                participantsIndex.url(toValue(conversationId), {
                    query: { cursor },
                }),
            );
            if (request !== latestRequest) return;

            participants.value = cursor
                ? [...participants.value, ...page.data]
                : page.data;
            hasMore.value = page.pagination.has_more;
            nextCursor = page.pagination.next_cursor;
            hasLoaded.value = true;
        } catch {
            if (request !== latestRequest) return;

            toast.error('Unable to load the members.');
        } finally {
            if (request === latestRequest) isLoading.value = false;
        }
    };

    /** Reloads from the first page, so the list reflects who joined or left. */
    const load = () => fetchPage(null);

    const loadMore = () => {
        if (hasMore.value && !isLoading.value) void fetchPage(nextCursor);
    };

    watch(
        () => toValue(conversationId),
        () => {
            latestRequest++;
            participants.value = [];
            hasMore.value = false;
            hasLoaded.value = false;
            isLoading.value = false;
            nextCursor = null;
        },
    );

    return { participants, hasMore, isLoading, hasLoaded, load, loadMore };
}
