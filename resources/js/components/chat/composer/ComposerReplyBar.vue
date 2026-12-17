<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { attachmentSummary, stripChatFormatting } from '@/lib/chatText';
import { authorName } from '@/lib/users';
import type { ChatMessage } from '@/types/chat';
import { CornerUpLeft, X } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    replyTo: ChatMessage;
}>();

const emit = defineEmits<{
    cancel: [];
}>();

const replyText = computed(() => stripChatFormatting(props.replyTo.body));

const replySnippet = computed(() => {
    if (replyText.value) {
        return replyText.value;
    }

    const attachmentCount = props.replyTo.attachments?.length ?? 0;

    return attachmentCount > 0 ? attachmentSummary(attachmentCount) : 'Message';
});
</script>

<template>
    <div
        class="flex items-center gap-2.5 border-b border-border bg-muted/50 py-2 pr-2 pl-3 text-sm"
    >
        <CornerUpLeft
            class="size-4 shrink-0 text-muted-foreground"
            aria-hidden="true"
        />
        <div class="flex min-w-0 flex-1 items-baseline gap-1.5">
            <span class="shrink-0 text-muted-foreground">
                Replying to
                <span class="font-semibold text-foreground">
                    @{{ authorName(replyTo.user) }}
                </span>
            </span>
            <span
                class="truncate text-muted-foreground/80"
                :class="{ italic: !replyText }"
            >
                {{ replySnippet }}
            </span>
        </div>
        <Tooltip>
            <TooltipTrigger as-child>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-6 shrink-0 rounded-md text-muted-foreground hover:text-foreground"
                    aria-label="Cancel reply"
                    @click="emit('cancel')"
                >
                    <X class="size-3.5" />
                </Button>
            </TooltipTrigger>
            <TooltipContent side="top">Cancel reply</TooltipContent>
        </Tooltip>
    </div>
</template>
