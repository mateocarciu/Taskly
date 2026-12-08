<script setup lang="ts">
import MessageEditedBadge from '@/components/chat/message/MessageEditedBadge.vue';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    formatChatFullDateTime,
    formatChatTimestamp,
} from '@/composables/useDateFormatter';
import { useToday } from '@/composables/useToday';
import type { ChatMessage } from '@/types/chat';
import { computed } from 'vue';

const props = defineProps<{
    message: ChatMessage;
}>();

const today = useToday();

// Reading `today` makes the "today → time only" rule re-evaluate after midnight.
const displayTimestamp = computed(() =>
    formatChatTimestamp(props.message.created_at, today.value),
);
const fullDateTime = computed(() =>
    formatChatFullDateTime(props.message.created_at),
);
</script>

<template>
    <div class="mb-0.5 flex flex-wrap items-baseline gap-2">
        <span class="text-sm font-semibold text-foreground">
            {{ message.user?.name || 'Unknown' }}
        </span>

        <Tooltip>
            <TooltipTrigger as-child>
                <time
                    :datetime="message.created_at"
                    class="cursor-default text-[11px] font-medium text-muted-foreground tabular-nums"
                >
                    {{ displayTimestamp }}
                </time>
            </TooltipTrigger>
            <TooltipContent side="top">
                {{ fullDateTime }}
            </TooltipContent>
        </Tooltip>

        <MessageEditedBadge
            v-if="message.edited_at"
            :edited-at="message.edited_at"
        />
    </div>
</template>
