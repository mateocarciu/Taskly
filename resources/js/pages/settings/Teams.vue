<script setup lang="ts">
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import CreateTeamDialog from '@/components/teams/CreateTeamDialog.vue';
import TeamSwitcher from '@/components/teams/TeamSwitcher.vue';
import TeamMembersCard from '@/components/teams/TeamMembersCard.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { index as teamsIndex } from '@/routes/teams';
import type { BreadcrumbItem, Paginated, Team, TeamMember } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { PencilLine, Plus, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    teams: (Team & { users_count: number; is_current: boolean })[];
    currentTeamId: number | null;
    members: Paginated<TeamMember> | null;
    filters: { search: string };
    canManage: boolean;
    isOwner: boolean;
}>();

const breadcrumbItems: BreadcrumbItem[] = [
    { title: 'Team settings', href: teamsIndex.url() },
];

const isCreateTeamOpen = ref(false);
const isDeleteTeamOpen = ref(false);

const page = usePage();
const currentTeam = computed(() => page.props.currentTeam as Team | null);
const currentTeamName = computed(() => currentTeam.value?.name ?? '');

const renameForm = useForm({ name: currentTeamName.value });

const renameCurrentTeam = () => {
    if (!props.currentTeamId) return;
    renameForm.patch(`/settings/teams/${props.currentTeamId}`, {
        preserveScroll: true,
        onSuccess: () => toast.success('Team renamed successfully.'),
    });
};

watch(currentTeamName, (name) => {
    renameForm.defaults('name', name);
    renameForm.name = name;
    renameForm.clearErrors();
});

const deleteTeam = () => {
    if (!props.currentTeamId) return;
    router.delete(`/settings/teams/${props.currentTeamId}`, {
        onSuccess: () => {
            isDeleteTeamOpen.value = false;
            toast.success('Team deleted.');
        },
    });
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="Team settings" />

        <SettingsLayout>
            <CreateTeamDialog v-model:open="isCreateTeamOpen" />

            <ConfirmDeleteDialog
                v-model:open="isDeleteTeamOpen"
                title="Delete team"
                :description="`Delete '${currentTeamName}'? All tasks, columns, and tags in this team will be permanently deleted.`"
                confirm-text="Delete team"
                @confirm="deleteTeam"
            />

            <div class="space-y-6">
                <div
                    class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
                >
                    <HeadingSmall
                        title="Team settings"
                        description="Switch your active team and manage your current workspace"
                    />
                    <Button v-if="canManage" @click="isCreateTeamOpen = true">
                        <Plus class="size-4" />
                        Create team
                    </Button>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Active team</CardTitle>
                        <CardDescription>
                            Switch your active team or rename the current one.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div class="max-w-sm">
                            <TeamSwitcher />
                        </div>
                        <p class="text-sm text-muted-foreground">
                            {{ teams.length }} team{{
                                teams.length > 1 ? 's' : ''
                            }}
                            available.
                        </p>

                        <div
                            v-if="canManage && currentTeamId"
                            class="border-t pt-4"
                        >
                            <form
                                class="space-y-3"
                                @submit.prevent="renameCurrentTeam"
                            >
                                <div class="grid gap-2">
                                    <Label for="rename-team-name"
                                        >Team name</Label
                                    >
                                    <Input
                                        id="rename-team-name"
                                        v-model="renameForm.name"
                                        type="text"
                                        placeholder="New team name"
                                        required
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    :disabled="
                                        renameForm.processing || !currentTeamId
                                    "
                                >
                                    <PencilLine class="size-4" />
                                    Save changes
                                </Button>
                            </form>
                        </div>
                    </CardContent>
                </Card>

                <TeamMembersCard
                    v-if="members && currentTeamId"
                    :team-id="currentTeamId"
                    :team-name="currentTeamName"
                    :members="members"
                    :filters="filters"
                    :can-manage="canManage"
                    :is-owner="isOwner"
                />

                <Card
                    v-if="isOwner && currentTeamId"
                    class="border-destructive/40"
                >
                    <CardHeader>
                        <CardTitle class="text-base text-destructive"
                            >Danger zone</CardTitle
                        >
                        <CardDescription>
                            Permanently delete this team and all its data. This
                            action cannot be undone.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Button
                            variant="destructive"
                            @click="isDeleteTeamOpen = true"
                        >
                            <Trash2 class="size-4" />
                            Delete team
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
