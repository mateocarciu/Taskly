<script setup lang="ts">
import UserPickerList from '@/components/chat/UserPickerList.vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import type { ChatUser } from '@/types/chat';

defineProps<{
    users: ChatUser[];
    error?: string;
}>();

defineEmits<{
    activate: [userId: number];
}>();

const userIds = defineModel<number[]>('userIds', { required: true });
</script>

<template>
    <div class="grid gap-2">
        <Label>To</Label>
        <UserPickerList
            v-model="userIds"
            :users="users"
            search-placeholder="Search by name or email"
            @activate="$emit('activate', $event)"
        />
        <InputError :message="error" />
    </div>
</template>
