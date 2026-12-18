<script setup lang="ts">
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog.vue';
import InputError from '@/components/InputError.vue';
import PaginatedListCard from '@/components/settings/PaginatedListCard.vue';
import TeamMemberRow from '@/components/teams/TeamMemberRow.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import UserCombobox from '@/components/users/UserCombobox.vue';
import { useQuerySearch } from '@/composables/useQuerySearch';
import { index as teamsIndex } from '@/routes/teams';
import type { Paginated, TeamMember } from '@/types';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { Search, UserPlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    teamId: number;
    teamName: string;
    members: Paginated<TeamMember>;
    filters: { search: string };
    canManage: boolean;
    isOwner: boolean;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);

const { search } = useQuerySearch(teamsIndex.url(), props.filters.search, [
    'members',
    'filters',
]);

const memberToRemove = ref<TeamMember | null>(null);
const isRemoveMemberOpen = ref(false);

const memberRequestOptions = { preserveScroll: true, preserveState: true };

const addMemberForm = useForm<{ user_id: number | null }>({ user_id: null });

const addMember = () => {
    addMemberForm.post(`/settings/teams/${props.teamId}/members`, {
        ...memberRequestOptions,
        onSuccess: () => {
            addMemberForm.reset();
            toast.success('Member added successfully.');
        },
    });
};

const confirmRemoveMember = (member: TeamMember) => {
    memberToRemove.value = member;
    isRemoveMemberOpen.value = true;
};

const removeMember = () => {
    if (!memberToRemove.value) return;
    router.delete(
        `/settings/teams/${props.teamId}/members/${memberToRemove.value.id}`,
        {
            ...memberRequestOptions,
            onSuccess: () => {
                isRemoveMemberOpen.value = false;
                memberToRemove.value = null;
                toast.success('Member removed.');
            },
        },
    );
};

const promote = (member: TeamMember) => {
    router.patch(
        `/settings/teams/${props.teamId}/members/${member.id}/promote`,
        {},
        {
            ...memberRequestOptions,
            onSuccess: () => toast.success(`${member.name} promoted to admin.`),
        },
    );
};

const demote = (member: TeamMember) => {
    router.patch(
        `/settings/teams/${props.teamId}/members/${member.id}/demote`,
        {},
        {
            ...memberRequestOptions,
            onSuccess: () => toast.success(`${member.name} demoted to member.`),
        },
    );
};

const canRemoveMember = (member: TeamMember) => {
    if (!props.canManage) return false;
    if (member.id === user.value?.id) return false;
    if (member.role === 'owner' || member.role === 'admin') return false;
    return true;
};

const canPromote = (member: TeamMember) =>
    props.canManage && member.role === 'member';
const canDemote = (member: TeamMember) =>
    props.isOwner && member.role === 'admin';

const membersEmptyMessage = computed(() =>
    props.filters.search
        ? `No members match “${props.filters.search}”.`
        : 'No members found in this team.',
);
</script>

<template>
    <ConfirmDeleteDialog
        v-model:open="isRemoveMemberOpen"
        title="Remove member"
        :description="`Are you sure you want to remove ${memberToRemove?.name} from the team?`"
        confirm-text="Remove"
        @confirm="removeMember"
    />

    <PaginatedListCard
        title="Members"
        :description="`People with access to ${teamName}.`"
        :page="members"
        :empty-message="membersEmptyMessage"
        :noun="['member', 'members']"
    >
        <template #toolbar>
            <div class="relative">
                <Search
                    class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    type="search"
                    placeholder="Search by name or email"
                    aria-label="Search members"
                    class="h-9 pl-9"
                />
            </div>
        </template>

        <template #item="{ item }">
            <TeamMemberRow
                :member="item"
                :is-current-user="item.id === user?.id"
                :can-promote="canPromote(item)"
                :can-demote="canDemote(item)"
                :can-remove="canRemoveMember(item)"
                @promote="promote(item)"
                @demote="demote(item)"
                @remove="confirmRemoveMember(item)"
            />
        </template>

        <template v-if="canManage" #footer>
            <form class="flex gap-2 border-t pt-4" @submit.prevent="addMember">
                <div class="min-w-0 flex-1">
                    <UserCombobox
                        v-model="addMemberForm.user_id"
                        placeholder="Add someone to this team"
                        heading="Add to team"
                        :outside-team-id="teamId"
                    />
                </div>
                <Button
                    type="submit"
                    :disabled="
                        addMemberForm.processing ||
                        addMemberForm.user_id === null
                    "
                >
                    <UserPlus class="size-4" />
                    Add
                </Button>
            </form>
            <InputError :message="addMemberForm.errors.user_id" />
        </template>
    </PaginatedListCard>
</template>
