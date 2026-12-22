<script setup lang="ts">
import type { PendingFile } from '@/types/chat';
import { formatBytes } from '@/lib/utils';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { FileText, X } from '@lucide/vue';

defineProps<{
    files: PendingFile[];
    /** Ids of files that are part of the in-flight send (cannot be removed). */
    busyIds: ReadonlySet<string>;
}>();

const emit = defineEmits<{
    remove: [id: string];
}>();

const fileExtension = (name: string): string => {
    const dotIndex = name.lastIndexOf('.');

    return dotIndex > 0 && dotIndex < name.length - 1
        ? name.slice(dotIndex + 1, dotIndex + 5).toUpperCase()
        : 'FILE';
};
</script>

<template>
    <ul class="flex flex-wrap gap-2 px-3 pt-3" aria-label="Attachments">
        <li
            v-for="pending in files"
            :key="pending.id"
            class="group/chip relative transition-opacity"
            :class="{ 'opacity-60': busyIds.has(pending.id) }"
            :aria-busy="busyIds.has(pending.id) || undefined"
        >
            <Tooltip v-if="pending.previewUrl">
                <TooltipTrigger as-child>
                    <div
                        class="size-16 overflow-hidden rounded-lg border border-border bg-muted"
                    >
                        <img
                            :src="pending.previewUrl"
                            :alt="pending.file.name"
                            class="size-full object-cover"
                        />
                    </div>
                </TooltipTrigger>
                <TooltipContent>{{ pending.file.name }}</TooltipContent>
            </Tooltip>
            <Tooltip v-else>
                <TooltipTrigger as-child>
                    <div
                        class="flex h-16 w-52 items-center gap-2.5 rounded-lg border border-border bg-muted/40 px-2.5"
                    >
                        <div
                            class="flex size-10 shrink-0 flex-col items-center justify-center rounded-md bg-primary/10 text-primary"
                        >
                            <FileText class="size-4" aria-hidden="true" />
                            <span
                                class="mt-0.5 text-[9px] leading-none font-semibold"
                            >
                                {{ fileExtension(pending.file.name) }}
                            </span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-medium">
                                {{ pending.file.name }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ formatBytes(pending.file.size) }}
                            </p>
                        </div>
                    </div>
                </TooltipTrigger>
                <TooltipContent>{{ pending.file.name }}</TooltipContent>
            </Tooltip>
            <Tooltip>
                <TooltipTrigger as-child>
                    <button
                        type="button"
                        class="absolute -top-1.5 -right-1.5 flex size-5 items-center justify-center rounded-full border border-border bg-background text-muted-foreground opacity-100 shadow-sm transition-opacity hover:text-foreground focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:opacity-0 sm:group-hover/chip:opacity-100"
                        :aria-label="`Remove ${pending.file.name}`"
                        :disabled="busyIds.has(pending.id)"
                        @click="emit('remove', pending.id)"
                    >
                        <X class="size-3" />
                    </button>
                </TooltipTrigger>
                <TooltipContent side="top">Remove attachment</TooltipContent>
            </Tooltip>
        </li>
    </ul>
</template>
