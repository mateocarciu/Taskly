<script setup lang="ts">
import EditedBadge from '@/components/discussion/EditedBadge.vue';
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
import { computed } from 'vue';

const props = defineProps<{
    name: string;
    createdAt: string;
    editedAt?: string | null;
}>();

const today = useToday();

// Reading `today` makes the "today → time only" rule re-evaluate after midnight.
const displayTimestamp = computed(() =>
    formatChatTimestamp(props.createdAt, today.value),
);
const fullDateTime = computed(() => formatChatFullDateTime(props.createdAt));
</script>

<template>
    <div class="mb-0.5 flex flex-wrap items-baseline gap-2">
        <span class="text-sm font-semibold text-foreground">
            {{ name }}
        </span>

        <Tooltip>
            <TooltipTrigger as-child>
                <time
                    :datetime="createdAt"
                    class="cursor-default text-[11px] font-medium text-muted-foreground tabular-nums"
                >
                    {{ displayTimestamp }}
                </time>
            </TooltipTrigger>
            <TooltipContent side="top">
                {{ fullDateTime }}
            </TooltipContent>
        </Tooltip>

        <EditedBadge v-if="editedAt" :edited-at="editedAt" />
    </div>
</template>
