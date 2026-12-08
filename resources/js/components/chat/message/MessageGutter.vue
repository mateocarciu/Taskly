<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    formatChatFullDateTime,
    formatShortTime,
} from '@/composables/useDateFormatter';
import { useInitials } from '@/composables/useInitials';
import type { ChatMessage } from '@/types/chat';
import { computed } from 'vue';

/**
 * Left column of a message: the author's avatar for a group starter, or a
 * hover-revealed time for a grouped follow-up.
 */
const props = defineProps<{
    message: ChatMessage;
    grouped: boolean;
}>();

const { getInitials } = useInitials();

const gutterTime = computed(() => formatShortTime(props.message.created_at));
const fullDateTime = computed(() =>
    formatChatFullDateTime(props.message.created_at),
);
</script>

<template>
    <div v-if="!grouped" class="shrink-0 pt-0.5">
        <Avatar class="size-9 border border-border/80 shadow-2xs">
            <AvatarFallback
                class="bg-primary/10 text-xs font-semibold text-primary"
            >
                {{ getInitials(message.user?.name || '') }}
            </AvatarFallback>
        </Avatar>
    </div>
    <div
        v-else
        class="flex w-9 shrink-0 items-center justify-end pt-1 select-none"
    >
        <Tooltip>
            <TooltipTrigger as-child>
                <time
                    :datetime="message.created_at"
                    class="text-[10px] font-medium text-muted-foreground tabular-nums opacity-0 transition-opacity group-focus-within/msg:opacity-100 group-hover/msg:opacity-100 pointer-coarse:opacity-100"
                >
                    {{ gutterTime }}
                </time>
            </TooltipTrigger>
            <TooltipContent side="top">
                {{ fullDateTime }}
            </TooltipContent>
        </Tooltip>
    </div>
</template>
