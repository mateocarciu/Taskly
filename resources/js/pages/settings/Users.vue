<script setup lang="ts">
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import PaginatedListCard from '@/components/settings/PaginatedListCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import CreateUserDialog from '@/components/users/CreateUserDialog.vue';
import ManagedUserRow from '@/components/users/ManagedUserRow.vue';
import { useQuerySearch } from '@/composables/useQuerySearch';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { index as usersIndex } from '@/routes/settings/users';
import type { BreadcrumbItem, Paginated, User } from '@/types';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Search, UserPlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

const props = defineProps<{
    users: Paginated<User>;
    filters: { search: string };
    isOwner: boolean;
}>();

const breadcrumbItems: BreadcrumbItem[] = [
    { title: 'User Management', href: usersIndex.url() },
];

const page = usePage();
const currentUser = computed(() => page.props.auth.user);

const { search } = useQuerySearch(usersIndex.url(), props.filters.search, [
    'users',
    'filters',
]);

const isCreateUserOpen = ref(false);

const userToDelete = ref<User | null>(null);
const isDeleteUserOpen = ref(false);

const confirmDeleteUser = (user: User) => {
    userToDelete.value = user;
    isDeleteUserOpen.value = true;
};

const deleteUser = () => {
    if (!userToDelete.value) return;
    router.delete(`/settings/users/${userToDelete.value.id}`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            isDeleteUserOpen.value = false;
            userToDelete.value = null;
            toast.success('User deleted.');
        },
    });
};

const userToTransfer = ref<User | null>(null);
const isTransferOwnershipOpen = ref(false);

const confirmTransferOwnership = (user: User) => {
    userToTransfer.value = user;
    isTransferOwnershipOpen.value = true;
};

const transferOwnership = () => {
    if (!userToTransfer.value) return;
    router.post(
        '/settings/users/transfer-ownership',
        { user_id: userToTransfer.value.id },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                isTransferOwnershipOpen.value = false;
                userToTransfer.value = null;
                toast.success('Ownership transferred successfully.');
            },
        },
    );
};

const isCurrentUser = (user: User) => user.id === currentUser.value?.id;

const canTransferTo = (user: User) => props.isOwner && !isCurrentUser(user);

const canDeleteUser = (user: User) =>
    props.isOwner && !isCurrentUser(user) && user.role !== 'owner';

const emptyMessage = computed(() =>
    props.filters.search
        ? `No users match “${props.filters.search}”.`
        : 'No users found.',
);
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="User Management" />

        <SettingsLayout>
            <CreateUserDialog
                v-model:open="isCreateUserOpen"
                :is-owner="isOwner"
            />

            <ConfirmDeleteDialog
                v-model:open="isDeleteUserOpen"
                title="Delete User"
                :description="`Are you sure you want to delete ${userToDelete?.name}? This action cannot be undone.`"
                confirm-text="Delete User"
                @confirm="deleteUser"
            />

            <ConfirmDeleteDialog
                v-model:open="isTransferOwnershipOpen"
                title="Transfer Ownership"
                :description="`Are you sure you want to transfer instance ownership to ${userToTransfer?.name}? You will be demoted to an admin.`"
                confirm-text="Transfer Ownership"
                @confirm="transferOwnership"
            />

            <div class="space-y-6">
                <div
                    class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
                >
                    <HeadingSmall
                        title="User Management"
                        description="Manage users and access across the entire instance."
                    />
                    <Button @click="isCreateUserOpen = true">
                        <UserPlus class="size-4" />
                        Create User
                    </Button>
                </div>

                <PaginatedListCard
                    title="All users"
                    description="People with access to this instance."
                    :page="users"
                    :empty-message="emptyMessage"
                    :noun="['user', 'users']"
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
                                aria-label="Search users"
                                class="h-9 pl-9"
                            />
                        </div>
                    </template>

                    <template #item="{ item }">
                        <ManagedUserRow
                            :user="item"
                            :is-current-user="isCurrentUser(item)"
                            :can-transfer="canTransferTo(item)"
                            :can-delete="canDeleteUser(item)"
                            @transfer="confirmTransferOwnership(item)"
                            @delete="confirmDeleteUser(item)"
                        />
                    </template>
                </PaginatedListCard>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
