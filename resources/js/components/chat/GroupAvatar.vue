<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import { cn } from '@/lib/utils';
import type { UserLabel } from '@/types/users';
import { computed } from 'vue';

const props = defineProps<{
    others: UserLabel[];
    participantCount: number;
    name: string;
    active: boolean;
}>();

const { getInitials } = useInitials();

/**
 * Two bubbles, as small as a single avatar: the first other person, then everyone
 * else, the current user included ("+3"), as the header counts them.
 */
const bubbles = computed(() => {
    const [first, second] = props.others;
    if (!first || !second) return null;

    return [getInitials(first.name), `+${props.participantCount - 1}`];
});
</script>

<template>
    <div class="relative size-8 shrink-0" aria-hidden="true">
        <template v-if="bubbles">
            <Avatar
                v-for="(label, index) in bubbles"
                :key="index"
                :class="
                    cn(
                        'absolute size-5 border-2',
                        index === 0 ? 'top-0 left-0' : 'right-0 bottom-0',
                        active
                            ? 'border-sidebar-accent bg-sidebar-accent'
                            : 'border-sidebar bg-sidebar',
                    )
                "
            >
                <AvatarFallback
                    class="bg-muted text-[8px] font-semibold text-muted-foreground tabular-nums"
                >
                    {{ label }}
                </AvatarFallback>
            </Avatar>
        </template>
        <Avatar v-else class="size-8 border border-sidebar-border">
            <AvatarFallback
                class="bg-muted text-[11px] font-semibold text-muted-foreground"
            >
                {{ getInitials(name) }}
            </AvatarFallback>
        </Avatar>
    </div>
</template>
