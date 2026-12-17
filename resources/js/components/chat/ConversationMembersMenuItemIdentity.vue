<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { useInitials } from '@/composables/useInitials';
import type { ChatParticipant } from '@/types/chat';

defineProps<{
    member: ChatParticipant;
    isCurrentUser: boolean;
}>();

const { getInitials } = useInitials();
</script>

<template>
    <Avatar class="size-7">
        <AvatarFallback class="bg-muted text-[11px] font-medium">
            {{ getInitials(member.name) }}
        </AvatarFallback>
    </Avatar>
    <span class="min-w-0 flex-1 truncate">
        {{ member.name }}
        <span v-if="isCurrentUser" class="text-muted-foreground">(you)</span>
    </span>
    <Badge v-if="member.role === 'admin'" variant="outline" class="text-[10px]">
        Admin
    </Badge>
</template>
