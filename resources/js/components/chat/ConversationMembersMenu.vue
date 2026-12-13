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
import { Spinner } from '@/components/ui/spinner';
import AvatarStack from '@/components/users/AvatarStack.vue';
import { useConversationParticipants } from '@/composables/chat/conversation/useConversationParticipants';
import { socketHeaders } from '@/composables/chat/useChatSocket';
import { useConversationMeta } from '@/composables/chat/useConversationMeta';
import { useInitials } from '@/composables/useInitials';
import { store as storeConversation } from '@/routes/conversations';
import type { ChatConversation, ChatParticipant } from '@/types/chat';
import { useForm } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';

const props = defineProps<{
    conversation: ChatConversation;
}>();

const { getInitials } = useInitials();
const { currentUserId, memberCountLabel } = useConversationMeta(
    () => props.conversation,
);

const { participants, hasMore, isLoading, hasLoaded, load, loadMore } =
    useConversationParticipants(() => props.conversation.id);

// Reloaded on every opening, so the list shows who joined or left since.
const onOpenChange = (open: boolean) => {
    if (open) void load();
};

const directForm = useForm({
    type: 'direct' as const,
    user_ids: [] as number[],
});

/** Open (or create) the direct conversation with a member. */
const openDirectMessage = (user: ChatParticipant) => {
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
    <DropdownMenu @update:open="onOpenChange">
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                size="sm"
                class="h-8 px-1.5"
                :aria-label="`View members (${memberCountLabel})`"
            >
                <AvatarStack
                    :users="conversation.participant_preview"
                    :total="conversation.participant_count"
                />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-64">
            <DropdownMenuLabel class="flex items-center justify-between">
                <span>Members</span>
                <span
                    class="text-xs font-normal text-muted-foreground tabular-nums"
                >
                    {{ conversation.participant_count }}
                </span>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup class="max-h-72 overflow-y-auto">
                <DropdownMenuItem
                    v-for="member in participants"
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

                <div
                    v-if="isLoading"
                    class="flex justify-center py-3 text-muted-foreground"
                    role="status"
                    aria-label="Loading members"
                >
                    <Spinner class="size-4" />
                </div>
                <DropdownMenuItem
                    v-else-if="hasMore"
                    class="justify-center text-xs text-muted-foreground"
                    @select.prevent="loadMore"
                >
                    Load more
                </DropdownMenuItem>
                <p
                    v-else-if="hasLoaded && participants.length === 0"
                    class="px-2 py-3 text-center text-xs text-muted-foreground"
                >
                    No members.
                </p>
            </DropdownMenuGroup>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
