<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useConversationMeta } from '@/composables/chat/useConversationMeta';
import { useInitials } from '@/composables/useInitials';
import type { ChatConversation } from '@/types/chat';
import { Hash, Lock, Users } from '@lucide/vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        conversation: ChatConversation;
        /** `sm` for the header, `lg` for the conversation intro. */
        size?: 'sm' | 'lg';
    }>(),
    { size: 'sm' },
);

const { getInitials } = useInitials();
const { isChannel, isDirect, conversationTitle } = useConversationMeta(
    () => props.conversation,
);

const styles = {
    sm: {
        avatar: 'size-8',
        fallback: 'bg-primary/10 text-xs font-semibold text-primary',
        tile: 'flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground',
        icon: 'size-4',
    },
    lg: {
        avatar: 'size-16 shadow-sm',
        fallback: 'bg-primary/10 text-xl font-semibold text-primary',
        tile: 'flex size-16 items-center justify-center rounded-2xl bg-primary/10 text-primary shadow-xs ring-1 ring-primary/15',
        icon: 'size-7',
    },
} as const;

const style = computed(() => styles[props.size]);

/** Channels show a hash (or a lock when private), groups a people icon. */
const icon = computed(() => {
    if (!isChannel.value) return Users;

    return props.conversation.is_private ? Lock : Hash;
});
</script>

<template>
    <Avatar v-if="isDirect" :class="style.avatar">
        <AvatarFallback :class="style.fallback">
            {{ getInitials(conversationTitle) }}
        </AvatarFallback>
    </Avatar>
    <div v-else :class="style.tile">
        <component :is="icon" :class="style.icon" />
    </div>
</template>
