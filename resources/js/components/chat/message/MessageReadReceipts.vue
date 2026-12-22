<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useInitials } from '@/composables/useInitials';
import { formatNameList } from '@/lib/users';
import type { UserLabel } from '@/types/users';
import { Check } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    readers: UserLabel[];
    sent: boolean;
}>();

const { getInitials } = useInitials();

const MAX_AVATARS = 5;

const shownReaders = computed(() => props.readers.slice(0, MAX_AVATARS));
const hiddenCount = computed(
    () => props.readers.length - shownReaders.value.length,
);
const seenLabel = computed(
    () => `Seen by ${formatNameList(props.readers.map(({ name }) => name))}`,
);
</script>

<template>
    <div class="flex h-4 shrink-0 items-center justify-end px-4 sm:px-6">
        <span
            v-if="sent"
            class="flex items-center gap-0.5 text-[10px] text-muted-foreground/80"
        >
            <Check class="size-3" aria-hidden="true" />
            Sent
        </span>

        <Tooltip v-else-if="readers.length > 0">
            <TooltipTrigger as-child>
                <div
                    class="flex cursor-default items-center gap-1"
                    role="img"
                    :aria-label="seenLabel"
                >
                    <div class="flex -space-x-1">
                        <Avatar
                            v-for="reader in shownReaders"
                            :key="reader.id"
                            class="size-4 bg-background ring-2 ring-background"
                        >
                            <AvatarFallback
                                class="bg-primary/15 text-[8px] font-bold text-primary"
                            >
                                {{ getInitials(reader.name) }}
                            </AvatarFallback>
                        </Avatar>
                    </div>
                    <span
                        v-if="hiddenCount > 0"
                        class="text-[10px] text-muted-foreground tabular-nums"
                    >
                        +{{ hiddenCount }}
                    </span>
                </div>
            </TooltipTrigger>
            <TooltipContent side="top">{{ seenLabel }}</TooltipContent>
        </Tooltip>
    </div>
</template>
