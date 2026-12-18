<script setup lang="ts">
import ConversationMembersMenuItemIdentity from '@/components/chat/ConversationMembersMenuItemIdentity.vue';
import {
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
} from '@/components/ui/dropdown-menu';
import type { ChatParticipant } from '@/types/chat';
import { MessageSquare, UserMinus } from '@lucide/vue';

defineProps<{
    member: ChatParticipant;
    isCurrentUser: boolean;
    canRemove: boolean;
    /** "group" or "channel", for the remove action's label. */
    conversationLabel: string;
    disabled: boolean;
}>();

const emit = defineEmits<{
    message: [];
    remove: [];
}>();
</script>

<template>
    <DropdownMenuSub v-if="canRemove">
        <DropdownMenuSubTrigger class="group/member gap-2.5">
            <ConversationMembersMenuItemIdentity
                :member="member"
                :is-current-user="isCurrentUser"
            />
        </DropdownMenuSubTrigger>
        <DropdownMenuSubContent class="w-48">
            <DropdownMenuItem :disabled="disabled" @select="emit('message')">
                <MessageSquare class="size-4" />
                Send message
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem variant="destructive" @select="emit('remove')">
                <UserMinus class="size-4" />
                Remove from {{ conversationLabel }}
            </DropdownMenuItem>
        </DropdownMenuSubContent>
    </DropdownMenuSub>

    <DropdownMenuItem
        v-else
        class="group/member gap-2.5"
        :disabled="isCurrentUser || disabled"
        @select="emit('message')"
    >
        <ConversationMembersMenuItemIdentity
            :member="member"
            :is-current-user="isCurrentUser"
        />
    </DropdownMenuItem>
</template>
