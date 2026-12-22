<script setup lang="ts">
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { ref } from 'vue';

/**
 * Dropdown grid of emojis opened by the trigger passed in the default slot.
 *
 * When a tooltip is set, the trigger is wrapped in a Tooltip. Its popper context
 * would then capture the dropdown's anchor (the menu renders off-screen), so the
 * menu is explicitly positioned against a wrapper element around the trigger.
 */
withDefaults(
    defineProps<{
        emojis: readonly string[];
        tooltip?: string;
        heading?: string;
        itemLabel?: (emoji: string) => string;
        side?: 'top' | 'right' | 'bottom' | 'left';
        align?: 'start' | 'center' | 'end';
        large?: boolean;
    }>(),
    {
        tooltip: undefined,
        heading: undefined,
        itemLabel: (emoji: string) => emoji,
        side: 'bottom',
        align: 'start',
        large: false,
    },
);

const emit = defineEmits<{
    select: [emoji: string];
    closeAutoFocus: [event: Event];
}>();

const open = defineModel<boolean>('open', { default: false });

const anchor = ref<HTMLElement>();
</script>

<template>
    <span ref="anchor" class="inline-flex">
        <DropdownMenu v-model:open="open">
            <Tooltip v-if="tooltip">
                <TooltipTrigger as-child>
                    <DropdownMenuTrigger as-child>
                        <slot />
                    </DropdownMenuTrigger>
                </TooltipTrigger>
                <TooltipContent side="top">{{ tooltip }}</TooltipContent>
            </Tooltip>
            <DropdownMenuTrigger v-else as-child>
                <slot />
            </DropdownMenuTrigger>

            <DropdownMenuContent
                :reference="tooltip ? anchor : undefined"
                :side="side"
                :align="align"
                class="w-auto p-1.5"
                @close-auto-focus="emit('closeAutoFocus', $event)"
            >
                <p
                    v-if="heading"
                    class="px-1 pb-1.5 text-xs font-medium text-muted-foreground"
                >
                    {{ heading }}
                </p>
                <div class="grid grid-cols-6 gap-0.5">
                    <DropdownMenuItem
                        v-for="emoji in emojis"
                        :key="emoji"
                        class="flex cursor-pointer items-center justify-center rounded-md p-0"
                        :class="large ? 'size-9 text-xl' : 'size-7 text-base'"
                        :aria-label="itemLabel(emoji)"
                        @select="emit('select', emoji)"
                    >
                        {{ emoji }}
                    </DropdownMenuItem>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    </span>
</template>
