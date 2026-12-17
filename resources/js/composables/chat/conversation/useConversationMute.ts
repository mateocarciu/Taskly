import { useSidebarStore } from '@/composables/chat/sidebar/useSidebarStore';
import { mute } from '@/routes/conversations';
import type { ChatConversation } from '@/types/chat';
import { router, useHttp } from '@inertiajs/vue3';
import { computed, toValue, type MaybeRefOrGetter } from 'vue';
import { toast } from 'vue-sonner';

export function useConversationMute(
    conversation: MaybeRefOrGetter<ChatConversation>,
) {
    const http = useHttp<{ muted: boolean }>({ muted: false });
    const { findConversation, syncUnloadedDirectUnread } = useSidebarStore();

    const isMuted = computed(() => toValue(conversation).is_muted ?? false);

    const toggleMute = async () => {
        const { id } = toValue(conversation);
        const muted = !isMuted.value;

        http.muted = muted;

        try {
            await http.put(mute.url(id));
        } catch {
            toast.error(
                muted
                    ? 'Unable to mute this conversation.'
                    : 'Unable to unmute this conversation.',
            );

            return;
        }

        const row = findConversation(id);
        if (row) {
            row.is_muted = muted;
        } else {
            void syncUnloadedDirectUnread();
        }

        router.reload({ only: ['conversation'] });
        toast.success(muted ? 'Conversation muted' : 'Conversation unmuted');
    };

    return {
        isMuted,
        toggleMute,
        isProcessing: computed(() => http.processing),
    };
}
