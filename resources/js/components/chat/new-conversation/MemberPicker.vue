<script setup lang="ts">
import SelectedUserChips from '@/components/users/SelectedUserChips.vue';
import UserPickerList from '@/components/users/UserPickerList.vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import type { UserLabel } from '@/types/users';

defineProps<{
    teamId?: number | null;
    error?: string;
}>();

const selectedUsers = defineModel<UserLabel[]>('selectedUsers', {
    required: true,
});
</script>

<template>
    <div class="grid gap-2">
        <div class="flex items-center justify-between">
            <Label>Members</Label>
            <span
                v-if="selectedUsers.length > 0"
                class="text-xs text-muted-foreground tabular-nums"
            >
                {{ selectedUsers.length }} selected
            </span>
        </div>

        <SelectedUserChips v-model="selectedUsers" label="Selected members" />

        <UserPickerList
            v-model="selectedUsers"
            :team-id="teamId"
            exclude-self
            multiple
            search-placeholder="Add people by name or email"
        />
        <InputError :message="error" />
    </div>
</template>
