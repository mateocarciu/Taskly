<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import type { UserLabel } from '@/types/users';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        users: UserLabel[];
        total: number;
        max?: number;
    }>(),
    { max: 3 },
);

const { getInitials } = useInitials();

const shown = computed(() => props.users.slice(0, props.max));
const rest = computed(() => Math.max(props.total - shown.value.length, 0));
</script>

<template>
    <span class="flex items-center -space-x-1" aria-hidden="true">
        <Avatar
            v-for="user in shown"
            :key="user.id"
            class="size-7 border border-border bg-background ring-2 ring-background"
        >
            <AvatarFallback
                class="bg-muted text-[10px] font-medium text-muted-foreground"
            >
                {{ getInitials(user.name) }}
            </AvatarFallback>
        </Avatar>
        <span
            v-if="rest > 0"
            class="relative flex h-7 min-w-7 items-center justify-center rounded-full border border-border bg-muted px-1.5 text-[10px] font-medium text-muted-foreground tabular-nums ring-2 ring-background"
        >
            +{{ rest }}
        </span>
    </span>
</template>
