<script setup lang="ts">
import SelectedUserChips from '@/components/users/SelectedUserChips.vue';
import UserPickerList from '@/components/users/UserPickerList.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useSidebarStore } from '@/composables/chat/sidebar/useSidebarStore';
import { useSelectedUsers } from '@/composables/useSelectedUsers';
import { firstErrorFor } from '@/lib/formErrors';
import { store as storeParticipants } from '@/routes/conversations/participants';
import type { ChatConversation } from '@/types/chat';
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    conversation: ChatConversation;
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm<{ user_ids: number[] }>({
    user_ids: [],
});

const isChannel = computed(() => props.conversation.type === 'channel');

const conversationLabel = computed(() => {
    if (isChannel.value) return `#${props.conversation.name ?? 'channel'}`;

    return props.conversation.name ?? 'this group';
});

const description = computed(() => {
    if (isChannel.value && props.conversation.team) {
        return `Invite members of ${props.conversation.team.name} to join the conversation.`;
    }

    return 'Invite colleagues to join the conversation. They will see the full message history.';
});

const selectedUsers = useSelectedUsers((ids) => {
    form.user_ids = ids;
});

const userIdsError = computed(() => firstErrorFor(form.errors, 'user_ids'));

const canSubmit = computed(
    () => !form.processing && selectedUsers.value.length > 0,
);

const body = ref<HTMLElement | null>(null);

const focusSearch = async () => {
    await nextTick();
    body.value?.querySelector<HTMLElement>('input')?.focus();
};

watch(open, (isOpen) => {
    if (!isOpen) return;

    selectedUsers.value = [];
    form.clearErrors();
});

const { refreshConversation } = useSidebarStore();

const submit = () => {
    if (!canSubmit.value) return;

    const count = selectedUsers.value.length;

    form.submit(storeParticipants(props.conversation.id), {
        preserveScroll: true,
        preserveState: true,
        // Messages arrive through the conversation socket (system message), so only the
        // conversation meta and its sidebar row need refreshing.
        only: ['conversation'],
        onSuccess: () => {
            void refreshConversation(props.conversation.id);
            open.value = false;
            toast.success(
                count === 1 ? 'Member added' : `${count} members added`,
            );
        },
        onError: () => {
            toast.error('Please review the selected members.');
        },
    });
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="flex max-h-[90vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-[480px]"
            @open-auto-focus.prevent="focusSearch"
        >
            <DialogHeader class="space-y-1.5 px-6 pt-6 pb-4 text-left">
                <DialogTitle
                    >Add members to {{ conversationLabel }}</DialogTitle
                >
                <DialogDescription>{{ description }}</DialogDescription>
            </DialogHeader>

            <form
                id="add-participants-form"
                class="min-h-0 flex-1 overflow-y-auto px-6 pb-6"
                @submit.prevent="submit"
            >
                <div ref="body" class="grid gap-2">
                    <div class="flex items-center justify-between">
                        <Label>People</Label>
                        <span
                            v-if="selectedUsers.length > 0"
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            {{ selectedUsers.length }} selected
                        </span>
                    </div>

                    <SelectedUserChips
                        v-model="selectedUsers"
                        label="Selected people"
                    />

                    <UserPickerList
                        v-model="selectedUsers"
                        :conversation-id="conversation.id"
                        empty-message="Everyone is already in this conversation."
                        multiple
                    />
                    <InputError :message="userIdsError" />
                </div>
            </form>

            <DialogFooter class="border-t border-border bg-muted/30 px-6 py-4">
                <Button type="button" variant="ghost" @click="open = false">
                    Cancel
                </Button>
                <Button
                    type="submit"
                    form="add-participants-form"
                    :disabled="!canSubmit"
                >
                    <Spinner v-if="form.processing" />
                    Add
                    {{
                        selectedUsers.length > 1
                            ? `${selectedUsers.length} members`
                            : 'member'
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
