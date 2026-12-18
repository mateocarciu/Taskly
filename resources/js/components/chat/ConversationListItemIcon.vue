<script setup lang="ts">
import GroupAvatar from '@/components/chat/GroupAvatar.vue';
import PresenceDot from '@/components/chat/presence/PresenceDot.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { usePresenceStore } from '@/composables/chat/presence/usePresenceStore';
import { useInitials } from '@/composables/useInitials';
import type { ChatConversation } from '@/types/chat';
import type { UserLabel } from '@/types/users';
import { Hash, Lock } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    conversation: ChatConversation;
    otherParticipants: UserLabel[];
    displayName: string;
    active: boolean;
}>();

const { getInitials } = useInitials();
const { isOnline } = usePresenceStore();

const isPeerOnline = computed(() => {
    const peer = props.otherParticipants[0];

    return peer !== undefined && isOnline(peer.id);
});

const dotRingClass = computed(() =>
    props.active
        ? 'ring-sidebar-accent'
        : 'ring-sidebar group-hover/item:ring-[color-mix(in_srgb,var(--color-sidebar-accent)_60%,var(--color-sidebar))]',
);
</script>

<template>
    <template v-if="conversation.type === 'channel'">
        <Lock
            v-if="conversation.is_private"
            class="size-4 shrink-0 opacity-70"
            aria-label="Private channel"
        />
        <Hash v-else class="size-4 shrink-0 opacity-70" />
    </template>

    <span
        v-else-if="conversation.type === 'direct'"
        class="relative flex shrink-0"
    >
        <Avatar class="size-8 border border-sidebar-border">
            <AvatarFallback
                class="bg-primary/10 text-[11px] font-semibold text-primary"
            >
                {{ getInitials(displayName) }}
            </AvatarFallback>
        </Avatar>
        <PresenceDot v-if="isPeerOnline" :class="dotRingClass" />
    </span>

    <GroupAvatar
        v-else
        :others="otherParticipants"
        :participant-count="conversation.participant_count"
        :name="displayName"
        :active="active"
    />
</template>
