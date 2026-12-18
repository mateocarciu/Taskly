<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import UserOption from '@/components/users/UserOption.vue';
import UserSearchList from '@/components/users/UserSearchList.vue';
import { useInitials } from '@/composables/useInitials';
import { useResolvedUser } from '@/composables/useResolvedUser';
import type { AssigneeFilterValue } from '@/types';
import type { UserLabel, UserSummary } from '@/types/users';
import { User } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps<{
    selected: UserLabel | null;
    teamId: number | null;
}>();

const model = defineModel<AssigneeFilterValue>({ required: true });

const emit = defineEmits<{
    change: [];
}>();

const { getInitials } = useInitials();

const open = ref(false);
const selectedUserId = computed(() =>
    model.value === '' || model.value === 'unassigned' ? null : model.value,
);

const { user: selectedUser, remember } = useResolvedUser(
    selectedUserId,
    () => props.selected,
);

const label = computed(() => {
    if (model.value === 'unassigned') return 'Unassigned';

    return selectedUser.value?.name ?? 'All assignees';
});

const choose = (value: AssigneeFilterValue, user?: UserSummary) => {
    remember(user ?? null);
    model.value = value;
    open.value = false;
    emit('change');
};
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                variant="outline"
                size="sm"
                class="h-9 gap-1.5 border-dashed"
            >
                <User class="size-3.5 text-muted-foreground" />
                <span>Assignee:</span>
                <span
                    v-if="selectedUser"
                    class="flex items-center gap-1 font-normal text-foreground"
                >
                    <Avatar class="size-4.5 border border-border">
                        <AvatarFallback class="text-[8px] font-semibold">
                            {{ getInitials(selectedUser.name) }}
                        </AvatarFallback>
                    </Avatar>
                    {{ label }}
                </span>
                <span v-else class="font-normal text-muted-foreground">
                    {{ label }}
                </span>
            </Button>
        </PopoverTrigger>

        <PopoverContent align="start" class="w-72 overflow-hidden p-0">
            <p
                class="border-b border-border px-3 py-2 text-xs font-medium text-muted-foreground"
            >
                Filter by assignee
            </p>
            <UserSearchList
                :selected-ids="selectedUserId === null ? [] : [selectedUserId]"
                list-label="Filter by assignee"
                :team-id="teamId"
                @select="choose($event.id, $event)"
            >
                <template #options="{ isSearching }">
                    <template v-if="!isSearching">
                        <UserOption
                            name="All assignees"
                            avatar-text="All"
                            :selected="model === ''"
                            @click="choose('')"
                        />
                        <UserOption
                            name="Unassigned"
                            avatar-text="--"
                            :selected="model === 'unassigned'"
                            @click="choose('unassigned')"
                        />
                    </template>
                </template>
            </UserSearchList>
        </PopoverContent>
    </Popover>
</template>
