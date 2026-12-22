<script setup lang="ts">
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog.vue';
import ConversationMembersMenuItem from '@/components/chat/ConversationMembersMenuItem.vue';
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
import { useSidebarStore } from '@/composables/chat/sidebar/useSidebarStore';
import { socketHeaders } from '@/composables/chat/useChatSocket';
import { useConversationMeta } from '@/composables/chat/useConversationMeta';
import { store as storeConversation } from '@/routes/conversations';
import { destroy as destroyParticipant } from '@/routes/conversations/participants';
import type { ChatConversation, ChatParticipant } from '@/types/chat';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    conversation: ChatConversation;
}>();

const { currentUserId, memberCountLabel, canRemoveMembers } =
    useConversationMeta(() => props.conversation);
const { refreshConversation } = useSidebarStore();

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

const conversationLabel = computed(() =>
    props.conversation.type === 'channel' ? 'channel' : 'group',
);

const canRemove = (member: ChatParticipant) =>
    canRemoveMembers.value &&
    member.role === 'member' &&
    member.id !== currentUserId.value;

// Kept after the dialog closes, so its title doesn't change while it fades out.
const memberToRemove = ref<ChatParticipant | null>(null);
const isRemoveDialogOpen = ref(false);
const removeForm = useForm({});

const confirmRemoval = (member: ChatParticipant) => {
    memberToRemove.value = member;
    isRemoveDialogOpen.value = true;
};

const removeMember = () => {
    const member = memberToRemove.value;
    if (!member) return;

    removeForm.delete(
        destroyParticipant.url({
            conversation: props.conversation.id,
            member: member.id,
        }),
        {
            preserveScroll: true,
            preserveState: true,
            // The system message arrives through the conversation socket, so only the
            // conversation meta and its sidebar row need refreshing.
            only: ['conversation'],
            onSuccess: () => {
                void refreshConversation(props.conversation.id);
                isRemoveDialogOpen.value = false;
                toast.success(`${member.name} removed`);
            },
            onError: () => {
                toast.error(`Unable to remove ${member.name}.`);
            },
        },
    );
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
                <ConversationMembersMenuItem
                    v-for="member in participants"
                    :key="member.id"
                    :member="member"
                    :is-current-user="member.id === currentUserId"
                    :can-remove="canRemove(member)"
                    :conversation-label="conversationLabel"
                    :disabled="directForm.processing"
                    @message="openDirectMessage(member)"
                    @remove="confirmRemoval(member)"
                />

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

    <ConfirmDeleteDialog
        v-model:open="isRemoveDialogOpen"
        :title="`Remove ${memberToRemove?.name}?`"
        :description="`They will stop receiving messages from this ${conversationLabel}. A member can add them back later.`"
        confirm-text="Remove"
        :processing="removeForm.processing"
        @confirm="removeMember"
    />
</template>
