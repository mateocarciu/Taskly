<script setup lang="ts">
import AuthorAvatar from '@/components/discussion/AuthorAvatar.vue';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    formatChatFullDateTime,
    formatShortTime,
} from '@/composables/useDateFormatter';
import { authorName } from '@/lib/chatText';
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

const gutterTime = computed(() => formatShortTime(props.message.created_at));
const fullDateTime = computed(() =>
    formatChatFullDateTime(props.message.created_at),
);
</script>

<template>
    <div v-if="!grouped" class="shrink-0 pt-0.5">
        <AuthorAvatar
            :name="authorName(message.user)"
            :deleted="!message.user"
        />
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
