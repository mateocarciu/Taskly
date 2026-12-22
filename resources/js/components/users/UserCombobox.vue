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
import type { UserLabel, UserSummary } from '@/types/users';
import { ChevronsUpDown } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        selected?: UserLabel | null;
        noneLabel?: string;
        placeholder?: string;
        heading?: string;
        teamId?: number | null;
        outsideTeamId?: number | null;
    }>(),
    {
        selected: null,
        noneLabel: undefined,
        placeholder: 'Select a person',
        heading: undefined,
        teamId: null,
        outsideTeamId: null,
    },
);

const model = defineModel<number | null>({ required: true });

const { getInitials } = useInitials();

const open = ref(false);
const { user: current, remember } = useResolvedUser(
    model,
    () => props.selected,
);

const triggerLabel = computed(() => {
    if (current.value) return current.value.name;

    return model.value === null
        ? (props.noneLabel ?? props.placeholder)
        : props.placeholder;
});

const choose = (user: UserSummary | null) => {
    remember(user);
    model.value = user?.id ?? null;
    open.value = false;
};
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                type="button"
                variant="outline"
                class="h-9 w-full justify-between px-3"
            >
                <span class="flex min-w-0 items-center gap-2">
                    <Avatar class="size-6 border border-border">
                        <AvatarFallback class="text-[10px] font-semibold">
                            {{ current ? getInitials(current.name) : '--' }}
                        </AvatarFallback>
                    </Avatar>
                    <span
                        class="truncate text-sm"
                        :class="!current && 'text-muted-foreground'"
                    >
                        {{ triggerLabel }}
                    </span>
                </span>
                <ChevronsUpDown
                    class="ml-2 size-4 shrink-0 text-muted-foreground"
                />
            </Button>
        </PopoverTrigger>

        <PopoverContent
            align="start"
            class="w-(--reka-popover-trigger-width) min-w-64 overflow-hidden p-0"
        >
            <p
                v-if="heading"
                class="border-b border-border px-3 py-2 text-xs font-medium text-muted-foreground"
            >
                {{ heading }}
            </p>
            <UserSearchList
                :selected-ids="model === null ? [] : [model]"
                :list-label="heading ?? placeholder"
                :team-id="teamId"
                :outside-team-id="outsideTeamId"
                @select="choose"
            >
                <template #options="{ isSearching }">
                    <UserOption
                        v-if="noneLabel && !isSearching"
                        :name="noneLabel"
                        avatar-text="--"
                        :selected="model === null"
                        @click="choose(null)"
                    />
                </template>
            </UserSearchList>
        </PopoverContent>
    </Popover>
</template>
