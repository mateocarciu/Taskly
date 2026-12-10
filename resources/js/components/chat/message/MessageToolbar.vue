<script setup lang="ts">
import EmojiPickerMenu from '@/components/chat/EmojiPickerMenu.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { QUICK_REACTION_EMOJIS, REACTION_EMOJIS } from '@/lib/emojis';
import { MoreHorizontal, Pencil, Reply, SmilePlus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';

defineProps<{
    reactedEmojis: string[];
    canEdit: boolean;
    canDelete: boolean;
}>();

const emit = defineEmits<{
    react: [emoji: string];
    reply: [];
    edit: [];
    delete: [];
    menuCloseAutoFocus: [event: Event];
}>();

const isMenuOpen = ref(false);
const isReactionPickerOpen = ref(false);
const actionsAnchor = ref<HTMLElement>();

const react = (emoji: string) => {
    isReactionPickerOpen.value = false;
    isMenuOpen.value = false;
    emit('react', emoji);
};

const reactionLabel = (emoji: string) => `React with ${emoji}`;

const buttonClass =
    'flex size-7 items-center justify-center rounded-md text-muted-foreground transition-colors outline-none hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring';
</script>

<template>
    <!--
        Floating toolbar: revealed on hover and whenever focus is inside the
        message (keyboard). Touch screens have no hover, so there it collapses
        to an always-visible "more" button whose menu holds every action.
    -->
    <div
        class="pointer-events-none absolute -top-3 right-4 z-10 flex items-center gap-0.5 rounded-lg border border-border bg-background p-0.5 opacity-0 shadow-sm transition-opacity group-focus-within/msg:pointer-events-auto group-focus-within/msg:opacity-100 group-hover/msg:pointer-events-auto group-hover/msg:opacity-100 sm:right-6 pointer-coarse:pointer-events-auto pointer-coarse:top-0.5 pointer-coarse:border-transparent pointer-coarse:bg-transparent pointer-coarse:opacity-100 pointer-coarse:shadow-none"
        :class="{
            'pointer-events-auto opacity-100':
                isMenuOpen || isReactionPickerOpen,
        }"
    >
        <Tooltip v-for="emoji in QUICK_REACTION_EMOJIS" :key="emoji">
            <TooltipTrigger as-child>
                <button
                    type="button"
                    class="flex size-7 items-center justify-center rounded-md text-sm transition-colors outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring pointer-coarse:hidden"
                    :aria-label="reactionLabel(emoji)"
                    :aria-pressed="reactedEmojis.includes(emoji)"
                    @click="react(emoji)"
                >
                    {{ emoji }}
                </button>
            </TooltipTrigger>
            <TooltipContent side="top">{{
                reactionLabel(emoji)
            }}</TooltipContent>
        </Tooltip>

        <EmojiPickerMenu
            v-model:open="isReactionPickerOpen"
            :emojis="REACTION_EMOJIS"
            tooltip="Add reaction"
            align="end"
            :item-label="reactionLabel"
            @select="react"
        >
            <button
                type="button"
                :class="[buttonClass, 'pointer-coarse:hidden']"
                aria-label="Add reaction"
            >
                <SmilePlus class="size-3.5" />
            </button>
        </EmojiPickerMenu>

        <Tooltip>
            <TooltipTrigger as-child>
                <button
                    type="button"
                    :class="[buttonClass, 'pointer-coarse:hidden']"
                    aria-label="Reply"
                    @click="emit('reply')"
                >
                    <Reply class="size-3.5" />
                </button>
            </TooltipTrigger>
            <TooltipContent side="top">Reply</TooltipContent>
        </Tooltip>

        <span ref="actionsAnchor" class="inline-flex">
            <DropdownMenu v-model:open="isMenuOpen">
                <Tooltip>
                    <TooltipTrigger as-child>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                :class="[
                                    buttonClass,
                                    'data-[state=open]:bg-accent data-[state=open]:text-foreground',
                                ]"
                                aria-label="Message actions"
                            >
                                <MoreHorizontal class="size-3.5" />
                            </button>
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
                    <DropdownMenuSub>
                        <DropdownMenuSubTrigger>
                            <SmilePlus class="mr-2 size-3.5" />
                            <span>Add reaction</span>
                        </DropdownMenuSubTrigger>
                        <DropdownMenuSubContent class="w-48 p-1.5">
                            <div class="grid grid-cols-6 gap-1">
                                <DropdownMenuItem
                                    v-for="emoji in REACTION_EMOJIS"
                                    :key="emoji"
                                    class="flex size-7 cursor-pointer items-center justify-center rounded p-0 text-base"
                                    :aria-label="reactionLabel(emoji)"
                                    @select="react(emoji)"
                                >
                                    {{ emoji }}
                                </DropdownMenuItem>
                            </div>
                        </DropdownMenuSubContent>
                    </DropdownMenuSub>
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
