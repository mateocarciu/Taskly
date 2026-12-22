<script setup lang="ts">
import PresenceDot from '@/components/chat/presence/PresenceDot.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { usePresenceStore } from '@/composables/chat/presence/usePresenceStore';
import { useInitials } from '@/composables/useInitials';
import type { ChatParticipant } from '@/types/chat';
import { computed } from 'vue';

const props = defineProps<{
    member: ChatParticipant;
    isCurrentUser: boolean;
}>();

const { getInitials } = useInitials();
const { isOnline, isSelfOnline } = usePresenceStore();

const isMemberOnline = computed(() =>
    props.isCurrentUser ? isSelfOnline.value : isOnline(props.member.id),
);
</script>

<template>
    <span class="relative flex shrink-0">
        <Avatar class="size-7">
            <AvatarFallback class="bg-muted text-[11px] font-medium">
                {{ getInitials(member.name) }}
            </AvatarFallback>
        </Avatar>
        <PresenceDot
            v-if="isMemberOnline"
            class="ring-popover group-focus/member:ring-accent group-data-[state=open]/member:ring-accent"
        />
    </span>
    <span class="min-w-0 flex-1 truncate">
        {{ member.name }}
        <span v-if="isCurrentUser" class="text-muted-foreground">(you)</span>
    </span>
    <Badge v-if="member.role === 'admin'" variant="outline" class="text-[10px]">
        Admin
    </Badge>
</template>
