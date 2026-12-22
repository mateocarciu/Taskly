<script setup lang="ts">
import ChannelPanel from '@/components/chat/new-conversation/ChannelPanel.vue';
import {
    buildPayload,
    isFormComplete,
    modeCopy,
} from '@/components/chat/new-conversation/conversationForm';
import DirectMessagePanel from '@/components/chat/new-conversation/DirectMessagePanel.vue';
import GroupPanel from '@/components/chat/new-conversation/GroupPanel.vue';
import MemberPicker from '@/components/chat/new-conversation/MemberPicker.vue';
import ModePanelTransition from '@/components/chat/new-conversation/ModePanelTransition.vue';
import ModeTabs from '@/components/chat/new-conversation/ModeTabs.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useSelectedUsers } from '@/composables/useSelectedUsers';
import { firstErrorFor } from '@/lib/formErrors';
import { store } from '@/routes/conversations';
import type { UserSummary } from '@/types/users';
import type { ConversationMode, ConversationForm } from '@/types/chat';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

const props = withDefaults(
    defineProps<{
        initialMode?: ConversationMode;
        initialTeamId?: number | null;
    }>(),
    {
        initialMode: 'direct',
        initialTeamId: null,
    },
);

const open = defineModel<boolean>('open', { default: false });

const page = usePage();
const teams = computed(() => page.props.teams ?? []);

const form = useForm<ConversationForm>({
    type: props.initialMode,
    name: '',
    description: '',
    is_private: false,
    team_id: null,
    user_ids: [],
});

const selectedUsers = useSelectedUsers((ids) => {
    form.user_ids = ids;
});

const memberTeamId = computed(() =>
    form.type === 'channel' ? form.team_id : null,
);

watch(memberTeamId, (teamId) => {
    if (teamId !== null) selectedUsers.value = [];
});

const defaultTeamId = (): number | null => {
    const ids = teams.value.map((team) => team.id);

    if (props.initialTeamId && ids.includes(props.initialTeamId)) {
        return props.initialTeamId;
    }

    const currentTeamId = page.props.currentTeam?.id;
    if (currentTeamId && ids.includes(currentTeamId)) return currentTeamId;

    return ids[0] ?? null;
};

const body = ref<HTMLElement | null>(null);

const focusFirstField = async () => {
    await nextTick();
    body.value
        ?.querySelector<HTMLElement>('[data-autofocus], input, textarea')
        ?.focus();
};

// Start from a clean form every time the dialog opens, in the requested mode.
watch(open, (isOpen) => {
    if (!isOpen) return;

    form.type = props.initialMode;
    form.name = '';
    form.description = '';
    form.is_private = false;
    form.team_id = defaultTeamId();
    selectedUsers.value = [];
    form.clearErrors();
});

const setMode = (mode: ConversationMode) => {
    if (form.type === mode) return;

    form.type = mode;
    if (mode === 'direct')
        selectedUsers.value = selectedUsers.value.slice(0, 1);
    form.clearErrors();
};

const showsMemberPicker = computed(
    () => form.type === 'group' || (form.type === 'channel' && form.is_private),
);

const userIdsError = computed(() => firstErrorFor(form.errors, 'user_ids'));

const canSubmit = computed(() => !form.processing && isFormComplete(form));

const submit = () => {
    if (!canSubmit.value) return;

    const createdType = form.type;

    form.transform(buildPayload).submit(store(), {
        onSuccess: () => {
            open.value = false;

            if (createdType === 'group') toast.success('Group created');
            if (createdType === 'channel') toast.success('Channel created');
        },
        onError: () => {
            toast.error('Please review the highlighted fields.');
        },
    });
};

// Activating a person (double-click) opens the DM straight away.
const onActivateUser = (user: UserSummary) => {
    if (form.type !== 'direct') return;

    selectedUsers.value = [user];
    submit();
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="flex max-h-[90vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-[520px]"
            @open-auto-focus.prevent="focusFirstField"
        >
            <DialogHeader class="space-y-1.5 px-6 pt-6 pb-4 text-left">
                <DialogTitle>{{ modeCopy[form.type].title }}</DialogTitle>
                <DialogDescription>
                    {{ modeCopy[form.type].description }}
                </DialogDescription>
            </DialogHeader>

            <div class="px-6 pb-4">
                <ModeTabs :model-value="form.type" @select="setMode" />
            </div>

            <form
                id="new-conversation-form"
                class="min-h-0 flex-1 overflow-y-auto px-6 pb-6"
                @submit.prevent="submit"
            >
                <div ref="body">
                    <ModePanelTransition
                        :mode="form.type"
                        @entered="focusFirstField"
                    >
                        <DirectMessagePanel
                            v-if="form.type === 'direct'"
                            v-model:selected-users="selectedUsers"
                            :error="userIdsError"
                            @activate="onActivateUser"
                        />

                        <GroupPanel
                            v-else-if="form.type === 'group'"
                            v-model:name="form.name"
                            :error="form.errors.name"
                        />

                        <ChannelPanel
                            v-else
                            v-model:team-id="form.team_id"
                            v-model:name="form.name"
                            v-model:description="form.description"
                            v-model:is-private="form.is_private"
                            :teams="teams"
                            :errors="form.errors"
                        />

                        <template #after>
                            <MemberPicker
                                v-if="showsMemberPicker"
                                v-model:selected-users="selectedUsers"
                                :team-id="memberTeamId"
                                :error="userIdsError"
                            />
                        </template>
                    </ModePanelTransition>
                </div>
            </form>

            <DialogFooter
                class="border-t border-border bg-muted/30 px-6 py-4 sm:justify-between"
            >
                <p
                    class="hidden self-center text-xs text-muted-foreground sm:block"
                >
                    <template v-if="form.type === 'direct'">
                        Tip: double-click a person to open the chat.
                    </template>
                </p>
                <div class="flex flex-col-reverse gap-2 sm:flex-row">
                    <Button type="button" variant="ghost" @click="open = false">
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        form="new-conversation-form"
                        :disabled="!canSubmit"
                    >
                        <Spinner v-if="form.processing" />
                        {{ modeCopy[form.type].submit }}
                    </Button>
                </div>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
