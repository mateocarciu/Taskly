<script setup lang="ts">
import UserPickerList from '@/components/chat/UserPickerList.vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useInitials } from '@/composables/useInitials';
import type { ChatUser } from '@/types/chat';
import { X } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    users: ChatUser[];
    error?: string;
}>();

const userIds = defineModel<number[]>('userIds', { required: true });

const { getInitials } = useInitials();

const selectedUsers = computed(() =>
    userIds.value
        .map((id) => props.users.find((user) => user.id === id))
        .filter((user): user is ChatUser => user !== undefined),
);

const removeUser = (userId: number) => {
    userIds.value = userIds.value.filter((id) => id !== userId);
};
</script>

<template>
    <div class="grid gap-2">
        <div class="flex items-center justify-between">
            <Label>Members</Label>
            <span
                v-if="userIds.length > 0"
                class="text-xs text-muted-foreground tabular-nums"
            >
                {{ userIds.length }} selected
            </span>
        </div>

        <ul
            v-if="selectedUsers.length > 0"
            class="flex flex-wrap gap-1.5"
            aria-label="Selected members"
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
                    <TooltipContent side="top">Remove</TooltipContent>
                </Tooltip>
            </li>
        </ul>

        <UserPickerList
            v-model="userIds"
            :users="users"
            multiple
            search-placeholder="Add people by name or email"
        />
        <InputError :message="error" />
    </div>
</template>
