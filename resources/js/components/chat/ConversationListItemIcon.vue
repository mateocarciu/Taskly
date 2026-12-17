<script setup lang="ts">
import GroupAvatar from '@/components/chat/GroupAvatar.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import type { ChatConversation } from '@/types/chat';
import type { UserLabel } from '@/types/users';
import { Hash, Lock } from '@lucide/vue';

defineProps<{
    conversation: ChatConversation;
    otherParticipants: UserLabel[];
    displayName: string;
    active: boolean;
}>();

const { getInitials } = useInitials();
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

    <Avatar
        v-else-if="conversation.type === 'direct'"
        class="size-8 border border-sidebar-border"
    >
        <AvatarFallback
            class="bg-primary/10 text-[11px] font-semibold text-primary"
        >
            {{ getInitials(displayName) }}
        </AvatarFallback>
    </Avatar>

    <GroupAvatar
        v-else
        :others="otherParticipants"
        :participant-count="conversation.participant_count"
        :name="displayName"
        :active="active"
    />
</template>
