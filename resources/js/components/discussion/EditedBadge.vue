<script setup lang="ts">
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatChatFullDateTime } from '@/composables/useDateFormatter';
import { computed } from 'vue';

// Attributes (e.g. extra classes) go on the visible label, not the Tooltip root.
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    editedAt: string;
}>();

const editedDateTime = computed(() => formatChatFullDateTime(props.editedAt));
</script>

<template>
    <Tooltip>
        <TooltipTrigger as-child>
            <span
                v-bind="$attrs"
                class="cursor-default text-[10px] text-muted-foreground/80 italic"
            >
                (edited)
            </span>
        </TooltipTrigger>
        <TooltipContent side="top">
            Edited {{ editedDateTime }}
        </TooltipContent>
    </Tooltip>
</template>
