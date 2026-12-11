<script setup lang="ts">
import UserPickerList from '@/components/chat/UserPickerList.vue';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { Spinner } from '@/components/ui/spinner';
import { SIDEBAR_PROPS } from '@/composables/chat/sidebar/useSidebarConversations';
import { useInitials } from '@/composables/useInitials';
import { store as storeParticipants } from '@/routes/conversations/participants';
import type { ChatConversation, ChatUser } from '@/types/chat';
import { useForm } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    users: ChatUser[];
    conversation: ChatConversation;
}>();

const open = defineModel<boolean>('open', { default: false });

const { getInitials } = useInitials();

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

const participantIds = computed(
    () => new Set(props.conversation.participants.map((user) => user.id)),
);

/** Colleagues who are not in the conversation yet. Team eligibility is validated server-side. */
const candidates = computed(() =>
    props.users.filter((user) => !participantIds.value.has(user.id)),
);

const selectedUsers = computed(() =>
    form.user_ids
        .map((id) => candidates.value.find((user) => user.id === id))
        .filter((user): user is ChatUser => user !== undefined),
);

const userIdsError = computed<string | undefined>(() => {
    const entry = Object.entries(form.errors).find(([key]) =>
        key.startsWith('user_ids'),
    );
    const value: unknown = entry?.[1];

    if (Array.isArray(value)) return String(value[0] ?? '');

    return typeof value === 'string' ? value : undefined;
});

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

    form.user_ids = [];
    form.clearErrors();
});

// Drop selections that became participants meanwhile (e.g. added from another tab).
watch(candidates, (available) => {
    const availableIds = new Set(available.map((user) => user.id));
    const kept = form.user_ids.filter((id) => availableIds.has(id));

    if (kept.length !== form.user_ids.length) form.user_ids = kept;
});

const removeUser = (userId: number) => {
    form.user_ids = form.user_ids.filter((id) => id !== userId);
};

const submit = () => {
    if (!canSubmit.value) return;

    const count = selectedUsers.value.length;

    form.submit(storeParticipants(props.conversation.id), {
        preserveScroll: true,
        preserveState: true,
        // Messages arrive through the conversation socket (system message), so only the
        // conversation meta and the sidebar lists need refreshing.
        only: ['conversation', ...SIDEBAR_PROPS],
        onSuccess: () => {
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

                    <ul
                        v-if="selectedUsers.length > 0"
                        class="flex flex-wrap gap-1.5"
                        aria-label="Selected people"
                    >
                        <li
                            v-for="user in selectedUsers"
                            :key="user.id"
                            class="inline-flex h-7 items-center gap-1.5 rounded-full border border-border bg-muted/50 pr-1 pl-1 text-xs font-medium"
                        >
                            <span
                                class="inline-flex size-5 items-center justify-center rounded-full bg-primary/10 text-[9px] font-semibold text-primary"
                                aria-hidden="true"
                            >
                                {{ getInitials(user.name) }}
                            </span>
                            {{ user.name }}
                            <Tooltip>
                                <TooltipTrigger as-child>
                                    <button
                                        type="button"
                                        class="inline-flex size-5 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-background hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                                        :aria-label="`Remove ${user.name}`"
                                        @click="removeUser(user.id)"
                                    >
                                        <X class="size-3" />
                                    </button>
                                </TooltipTrigger>
                                <TooltipContent side="top"
                                    >Remove</TooltipContent
                                >
                            </Tooltip>
                        </li>
                    </ul>

                    <p
                        v-if="candidates.length === 0"
                        class="rounded-lg border border-dashed border-border px-4 py-8 text-center text-sm text-muted-foreground"
                    >
                        Everyone is already in this conversation.
                    </p>
                    <UserPickerList
                        v-else
                        v-model="form.user_ids"
                        :users="candidates"
                        multiple
                        search-placeholder="Search by name or email"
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
