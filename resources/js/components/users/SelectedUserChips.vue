<script setup lang="ts">
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useInitials } from '@/composables/useInitials';
import type { UserLabel } from '@/types/users';
import { X } from '@lucide/vue';

defineProps<{
    label: string;
}>();

defineSlots<{
    badge?: (props: { user: UserLabel }) => unknown;
}>();

const users = defineModel<UserLabel[]>({ required: true });

const { getInitials } = useInitials();

const remove = (userId: number) => {
    users.value = users.value.filter((user) => user.id !== userId);
};
</script>

<template>
    <ul
        v-if="users.length > 0"
        class="flex flex-wrap gap-1.5"
        :aria-label="label"
    >
        <li
            v-for="user in users"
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
            <slot name="badge" :user="user" />
            <Tooltip>
                <TooltipTrigger as-child>
                    <button
                        type="button"
                        class="inline-flex size-5 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-background hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                        :aria-label="`Remove ${user.name}`"
                        @click="remove(user.id)"
                    >
                        <X class="size-3" />
                    </button>
                </TooltipTrigger>
                <TooltipContent side="top">Remove</TooltipContent>
            </Tooltip>
        </li>
    </ul>
</template>
