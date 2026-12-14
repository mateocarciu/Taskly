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
import { useConversationMeta } from '@/composables/chat/useConversationMeta';
import { useSidebarStore } from '@/composables/chat/sidebar/useSidebarStore';
import { leave } from '@/routes/conversations';
import type { ChatConversation } from '@/types/chat';
import { useForm } from '@inertiajs/vue3';
import { LogOut, MoreVertical, UserPlus } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    conversation: ChatConversation;
}>();

const { displayTitle, canAddMembers } = useConversationMeta(
    () => props.conversation,
);

const isLeaveDialogOpen = ref(false);
const isAddMembersOpen = ref(false);
const leaveForm = useForm({});
const actionsAnchor = ref<HTMLElement>();

const { removeConversation } = useSidebarStore();

const leaveConversation = () => {
    const title = displayTitle.value;
    const conversationId = props.conversation.id;

    leaveForm.delete(leave.url(props.conversation.id), {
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
                <template v-if="canAddMembers">
                    <DropdownMenuItem @select="isAddMembersOpen = true">
                        <UserPlus class="size-4" />
                        Add members
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                </template>
                <DropdownMenuItem
                    variant="destructive"
                    @select="isLeaveDialogOpen = true"
                >
                    <LogOut class="size-4" />
                    Leave conversation
                </DropdownMenuItem>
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
