<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { Tag } from '@/types';
import { Pencil, Trash2 } from '@lucide/vue';

defineProps<{
    tag: Tag;
}>();

const emit = defineEmits<{
    edit: [];
    delete: [];
}>();
</script>

<template>
    <li class="flex items-center justify-between gap-3 px-4 py-3">
        <div class="flex min-w-0 flex-1 items-center gap-3">
            <span
                class="size-3.5 shrink-0 rounded-full border border-border"
                :style="{ backgroundColor: tag.color }"
            />
            <div class="min-w-0">
                <p class="truncate text-sm font-medium">{{ tag.name }}</p>
                <p class="truncate text-xs text-muted-foreground uppercase">
                    {{ tag.color }}
                </p>
            </div>
        </div>

        <div class="flex shrink-0 items-center gap-1">
            <Tooltip>
                <TooltipTrigger as-child>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        class="h-7 w-7 text-muted-foreground hover:bg-accent hover:text-accent-foreground"
                        :aria-label="`Edit ${tag.name}`"
                        @click="emit('edit')"
                    >
                        <Pencil class="size-3.5" />
                    </Button>
                </TooltipTrigger>
                <TooltipContent>Edit</TooltipContent>
            </Tooltip>
            <Tooltip>
                <TooltipTrigger as-child>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        class="h-7 w-7 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                        :aria-label="`Delete ${tag.name}`"
                        @click="emit('delete')"
                    >
                        <Trash2 class="size-3.5" />
                    </Button>
                </TooltipTrigger>
                <TooltipContent>Delete</TooltipContent>
            </Tooltip>
        </div>
    </li>
</template>
