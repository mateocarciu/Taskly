<script setup lang="ts">
import UserPickerList from '@/components/users/UserPickerList.vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import type { UserLabel, UserSummary } from '@/types/users';

defineProps<{
    error?: string;
}>();

defineEmits<{
    activate: [user: UserSummary];
}>();

const selectedUsers = defineModel<UserLabel[]>('selectedUsers', {
    required: true,
});
</script>

<template>
    <div class="grid gap-2">
        <Label>To</Label>
        <UserPickerList
            v-model="selectedUsers"
            exclude-self
            @activate="$emit('activate', $event)"
        />
        <InputError :message="error" />
    </div>
</template>
