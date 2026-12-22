<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useInitials } from '@/composables/useInitials';
import type { SidebarDelivery } from '@/types/chat';
import { Check } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    delivery: SidebarDelivery;
    dimmed: boolean;
}>();

const { getInitials } = useInitials();

const isSeen = computed(() => props.delivery.state === 'seen');
const label = computed(() =>
    isSeen.value ? `Seen by ${props.delivery.peer.name}` : 'Sent',
);
</script>

<template>
    <Tooltip>
        <TooltipTrigger as-child>
            <span
                class="flex size-3.5 shrink-0 items-center justify-center"
                :class="dimmed && 'opacity-50'"
                role="img"
                :aria-label="label"
            >
                <Avatar v-if="isSeen" class="size-3.5">
                    <AvatarFallback
                        class="bg-primary/15 text-[7px] font-bold text-primary"
                    >
                        {{ getInitials(delivery.peer.name) }}
                    </AvatarFallback>
                </Avatar>
                <Check
                    v-else
                    class="size-3 text-muted-foreground/80"
                    aria-hidden="true"
                />
            </span>
        </TooltipTrigger>
        <TooltipContent side="right">{{ label }}</TooltipContent>
    </Tooltip>
</template>
