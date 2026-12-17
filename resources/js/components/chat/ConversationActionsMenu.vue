<script setup lang="ts">
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog.vue';
import AddParticipantsDialog from '@/components/chat/AddParticipantsDialog.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { socketHeaders } from '@/composables/chat/useChatSocket';
import { useConversationMute } from '@/composables/chat/conversation/useConversationMute';
import { useConversationMeta } from '@/composables/chat/useConversationMeta';
import { useSidebarStore } from '@/composables/chat/sidebar/useSidebarStore';
import { leave } from '@/routes/conversations';
import type { ChatConversation } from '@/types/chat';
import { useForm } from '@inertiajs/vue3';
import { Bell, BellOff, LogOut, MoreVertical, UserPlus } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    conversation: ChatConversation;
}>();

const { displayTitle, canAddMembers, canLeave } = useConversationMeta(
    () => props.conversation,
);
const { isMuted, toggleMute, isProcessing } = useConversationMute(
    () => props.conversation,
);

const { removeConversation } = useSidebarStore();

const isLeaveDialogOpen = ref(false);
const isAddMembersOpen = ref(false);
const actionsAnchor = ref<HTMLElement>();
const leaveForm = useForm({});

const leaveConversation = () => {
    const title = displayTitle.value;
    const conversationId = props.conversation.id;

    leaveForm.delete(leave.url(conversationId), {
        headers: socketHeaders(),
        onSuccess: () => {
            removeConversation(conversationId);
            isLeaveDialogOpen.value = false;
            toast.success(`You left ${title}.`);
        },
        onError: () => {
            toast.error('Unable to leave this conversation.');
        },
    });
};
</script>

<template>
    <span ref="actionsAnchor" class="inline-flex">
        <DropdownMenu>
            <Tooltip>
                <TooltipTrigger as-child>
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8 text-muted-foreground"
                            aria-label="Conversation actions"
                        >
                            <MoreVertical class="size-4" />
                        </Button>
                    </DropdownMenuTrigger>
                </TooltipTrigger>
                <TooltipContent side="bottom">Actions</TooltipContent>
            </Tooltip>
            <DropdownMenuContent
                :reference="actionsAnchor"
                align="end"
                class="w-52"
            >
                <DropdownMenuItem
                    v-if="canAddMembers"
                    @select="isAddMembersOpen = true"
                >
                    <UserPlus class="size-4" />
                    Add members
                </DropdownMenuItem>
                <DropdownMenuItem :disabled="isProcessing" @select="toggleMute">
                    <Bell v-if="isMuted" class="size-4" />
                    <BellOff v-else class="size-4" />
                    {{ isMuted ? 'Unmute conversation' : 'Mute conversation' }}
                </DropdownMenuItem>
                <template v-if="canLeave">
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        variant="destructive"
                        @select="isLeaveDialogOpen = true"
                    >
                        <LogOut class="size-4" />
                        Leave conversation
                    </DropdownMenuItem>
                </template>
            </DropdownMenuContent>
        </DropdownMenu>
    </span>

    <ConfirmDeleteDialog
        v-model:open="isLeaveDialogOpen"
        :title="`Leave ${displayTitle}?`"
        description="You will stop receiving messages from this conversation. A member will need to add you back if you want to rejoin."
        confirm-text="Leave"
        @confirm="leaveConversation"
    />

    <AddParticipantsDialog
        v-if="canAddMembers"
        v-model:open="isAddMembersOpen"
        :conversation="conversation"
    />
</template>
