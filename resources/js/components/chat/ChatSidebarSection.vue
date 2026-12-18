<script setup lang="ts">
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { ChevronRight, Plus } from '@lucide/vue';
import { computed, useId } from 'vue';

const props = withDefaults(
    defineProps<{
        title: string;
        addLabel?: string;
        collapsed?: boolean;
        unreadCount?: number;
        forceOpen?: boolean;
    }>(),
    {
        addLabel: undefined,
        collapsed: false,
        unreadCount: 0,
        forceOpen: false,
    },
);

const emit = defineEmits<{
    toggle: [];
    add: [];
}>();

const contentId = useId();
const isOpen = computed(() => props.forceOpen || !props.collapsed);
const unreadLabel = computed(() =>
    props.unreadCount > 99 ? '99+' : String(props.unreadCount),
);
</script>

<template>
    <section class="space-y-0.5">
        <div class="group/section flex h-7 items-center gap-1 pr-1 pl-1">
            <button
                type="button"
                class="flex min-w-0 flex-1 items-center gap-1 rounded-sm px-1 py-0.5 text-left text-xs font-semibold text-muted-foreground transition-colors outline-none hover:text-sidebar-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring"
                :aria-expanded="isOpen"
                :aria-controls="contentId"
                @click="emit('toggle')"
            >
                <ChevronRight
                    class="size-3.5 shrink-0 transition-transform duration-150"
                    :class="isOpen && 'rotate-90'"
                />
                <span class="truncate">{{ title }}</span>
                <span
                    v-if="!isOpen && unreadCount > 0"
                    class="ml-1 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[10px] leading-none font-semibold text-primary-foreground tabular-nums"
                    :aria-label="`${unreadCount} unread`"
                >
                    {{ unreadLabel }}
                </span>
            </button>

            <Tooltip v-if="addLabel">
                <TooltipTrigger as-child>
                    <button
                        type="button"
                        class="inline-flex size-6 shrink-0 items-center justify-center rounded-md text-muted-foreground opacity-0 transition outline-none group-hover/section:opacity-100 hover:bg-sidebar-accent hover:text-sidebar-foreground focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-sidebar-ring"
                        :aria-label="addLabel"
                        @click="emit('add')"
                    >
                        <Plus class="size-3.5" />
                    </button>
                </TooltipTrigger>
                <TooltipContent side="right">{{ addLabel }}</TooltipContent>
            </Tooltip>
        </div>

        <div v-show="isOpen" :id="contentId" class="space-y-px pl-2">
            <slot />
        </div>
    </section>
</template>
