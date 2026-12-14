<script setup lang="ts">
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { MessageSquarePlus } from '@lucide/vue';

defineEmits<{
    newMessage: [];
}>();
</script>

<template>
    <div class="flex h-14 shrink-0 items-center justify-between px-4">
        <h2 class="text-[15px] font-semibold tracking-tight">Messages</h2>
        <Tooltip>
            <TooltipTrigger as-child>
                <button
                    type="button"
                    class="inline-flex size-8 items-center justify-center rounded-md text-muted-foreground transition-colors outline-none hover:bg-sidebar-accent hover:text-sidebar-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring"
                    aria-label="New message"
                    @click="$emit('newMessage')"
                >
                    <MessageSquarePlus class="size-4" />
                </button>
            </TooltipTrigger>
            <TooltipContent side="bottom">New message</TooltipContent>
        </Tooltip>
    </div>
</template>
