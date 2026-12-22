<script setup lang="ts">
import HoverToolbarButton from '@/components/discussion/HoverToolbarButton.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { MoreHorizontal, Pencil, Reply, Trash2 } from '@lucide/vue';
import { computed, ref, useSlots } from 'vue';

/**
 * Floating actions of a discussion entry, offset against DiscussionEntry's
 * padding: render it in that component's `toolbar` slot.
 */
const props = defineProps<{
    /** Accessible name of the "more" button, e.g. "Message actions". */
    actionsLabel: string;
    canEdit: boolean;
    canDelete: boolean;
    /** Keep it shown while a popover opened from the leading slot is open. */
    keepVisible?: boolean;
}>();

const emit = defineEmits<{
    reply: [];
    edit: [];
    delete: [];
    menuCloseAutoFocus: [event: Event];
}>();

const slots = useSlots();

// A menu holding only Reply would just repeat the Reply button.
const hasMenu = computed(
    () => props.canEdit || props.canDelete || !!slots['menu-start'],
);

const isMenuOpen = ref(false);
const actionsAnchor = ref<HTMLElement>();
</script>

<template>
    <!--
        Revealed on hover and whenever focus is inside the entry (keyboard).
        Touch screens have no hover, so there it collapses to an always-visible
        "more" button whose menu holds every action, or to Reply when there is
        no menu.
    -->
    <div
        class="pointer-events-none absolute -top-3 right-4 z-10 flex items-center gap-0.5 rounded-lg border border-border bg-background p-0.5 opacity-0 shadow-sm transition-opacity group-focus-within/msg:pointer-events-auto group-focus-within/msg:opacity-100 group-hover/msg:pointer-events-auto group-hover/msg:opacity-100 sm:right-6 pointer-coarse:pointer-events-auto pointer-coarse:top-0.5 pointer-coarse:border-transparent pointer-coarse:bg-transparent pointer-coarse:opacity-100 pointer-coarse:shadow-none"
        :class="{
            'pointer-events-auto opacity-100': isMenuOpen || keepVisible,
        }"
    >
        <slot />

        <Tooltip>
            <TooltipTrigger as-child>
                <HoverToolbarButton
                    :class="{ 'pointer-coarse:hidden': hasMenu }"
                    aria-label="Reply"
                    @click="emit('reply')"
                >
                    <Reply class="size-3.5" />
                </HoverToolbarButton>
            </TooltipTrigger>
            <TooltipContent side="top">Reply</TooltipContent>
        </Tooltip>

        <span v-if="hasMenu" ref="actionsAnchor" class="inline-flex">
            <DropdownMenu v-model:open="isMenuOpen">
                <Tooltip>
                    <TooltipTrigger as-child>
                        <DropdownMenuTrigger as-child>
                            <HoverToolbarButton
                                class="data-[state=open]:bg-accent data-[state=open]:text-foreground"
                                :aria-label="actionsLabel"
                            >
                                <MoreHorizontal class="size-3.5" />
                            </HoverToolbarButton>
                        </DropdownMenuTrigger>
                    </TooltipTrigger>
                    <TooltipContent side="top">Actions</TooltipContent>
                </Tooltip>
                <DropdownMenuContent
                    :reference="actionsAnchor"
                    align="end"
                    class="w-44"
                    @close-auto-focus="emit('menuCloseAutoFocus', $event)"
                >
                    <slot name="menu-start" />
                    <DropdownMenuItem @select="emit('reply')">
                        <Reply class="mr-2 size-3.5" />
                        <span>Reply</span>
                    </DropdownMenuItem>
                    <template v-if="canEdit || canDelete">
                        <DropdownMenuSeparator />
                        <DropdownMenuItem v-if="canEdit" @select="emit('edit')">
                            <Pencil class="mr-2 size-3.5" />
                            <span>Edit</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="canDelete"
                            class="text-destructive focus:bg-destructive/10 focus:text-destructive"
                            @select="emit('delete')"
                        >
                            <Trash2 class="mr-2 size-3.5" />
                            <span>Delete</span>
                        </DropdownMenuItem>
                    </template>
                </DropdownMenuContent>
            </DropdownMenu>
        </span>
    </div>
</template>
