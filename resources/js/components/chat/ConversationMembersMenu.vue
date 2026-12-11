<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { socketHeaders } from '@/composables/chat/useChatSocket';
import { useConversationMeta } from '@/composables/chat/useConversationMeta';
import { useInitials } from '@/composables/useInitials';
import { store as storeConversation } from '@/routes/conversations';
import type { ChatConversation, ChatUser } from '@/types/chat';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    conversation: ChatConversation;
}>();

const { getInitials } = useInitials();
const { currentUserId, participants, memberCountLabel } = useConversationMeta(
    () => props.conversation,
);

/** Admins first, then alphabetically. */
const sortedParticipants = computed(() =>
    [...participants.value].sort((a, b) => {
        if (a.role !== b.role) return a.role === 'admin' ? -1 : 1;

        return a.name.localeCompare(b.name);
    }),
);

const directForm = useForm({
    type: 'direct' as const,
    user_ids: [] as number[],
});

/** Open (or create) the direct conversation with a member. */
const openDirectMessage = (user: ChatUser) => {
    if (user.id === currentUserId.value) return;

    directForm.user_ids = [user.id];
    directForm.post(storeConversation.url(), {
        headers: socketHeaders(),
        onError: () => {
            toast.error(`Unable to open a conversation with ${user.name}.`);
        },
    });
};
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                size="sm"
                class="h-8 gap-2 px-2"
                :aria-label="`View members (${memberCountLabel})`"
            >
                <div class="flex -space-x-2">
                    <Avatar
                        v-for="member in sortedParticipants.slice(0, 3)"
                        :key="member.id"
                        class="size-6 ring-2 ring-background"
                    >
                        <AvatarFallback
                            class="bg-muted text-[10px] font-medium"
                        >
                            {{ getInitials(member.name) }}
                        </AvatarFallback>
                    </Avatar>
                </div>
                <span
                    class="text-xs font-medium text-muted-foreground tabular-nums"
                >
                    {{ participants.length }}
                </span>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-64">
            <DropdownMenuLabel class="flex items-center justify-between">
                <span>Members</span>
                <span class="text-xs font-normal text-muted-foreground">
                    {{ participants.length }}
                </span>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup class="max-h-72 overflow-y-auto">
                <DropdownMenuItem
                    v-for="member in sortedParticipants"
                    :key="member.id"
                    class="gap-2.5"
                    :disabled="
                        member.id === currentUserId || directForm.processing
                    "
                    @select="openDirectMessage(member)"
                >
                    <Avatar class="size-7">
                        <AvatarFallback
                            class="bg-muted text-[11px] font-medium"
                        >
                            {{ getInitials(member.name) }}
                        </AvatarFallback>
                    </Avatar>
                    <span class="min-w-0 flex-1 truncate">
                        {{ member.name }}
                        <span
                            v-if="member.id === currentUserId"
                            class="text-muted-foreground"
                        >
                            (you)
                        </span>
                    </span>
                    <Badge
                        v-if="member.role === 'admin'"
                        variant="outline"
                        class="text-[10px]"
                    >
                        Admin
                    </Badge>
                </DropdownMenuItem>
            </DropdownMenuGroup>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
