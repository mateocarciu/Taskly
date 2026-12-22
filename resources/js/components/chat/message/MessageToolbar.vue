<script setup lang="ts">
import EmojiPickerMenu from '@/components/chat/EmojiPickerMenu.vue';
import HoverToolbar from '@/components/discussion/HoverToolbar.vue';
import HoverToolbarButton from '@/components/discussion/HoverToolbarButton.vue';
import {
    DropdownMenuItem,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { QUICK_REACTION_EMOJIS, REACTION_EMOJIS } from '@/lib/emojis';
import { SmilePlus } from '@lucide/vue';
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

const isReactionPickerOpen = ref(false);

const react = (emoji: string) => {
    isReactionPickerOpen.value = false;
    emit('react', emoji);
};

const reactionLabel = (emoji: string) => `React with ${emoji}`;
</script>

<template>
    <HoverToolbar
        actions-label="Message actions"
        :can-edit="canEdit"
        :can-delete="canDelete"
        :keep-visible="isReactionPickerOpen"
        @reply="emit('reply')"
        @edit="emit('edit')"
        @delete="emit('delete')"
        @menu-close-auto-focus="emit('menuCloseAutoFocus', $event)"
    >
        <Tooltip v-for="emoji in QUICK_REACTION_EMOJIS" :key="emoji">
            <TooltipTrigger as-child>
                <HoverToolbarButton
                    class="text-sm pointer-coarse:hidden"
                    :aria-label="reactionLabel(emoji)"
                    :aria-pressed="reactedEmojis.includes(emoji)"
                    @click="react(emoji)"
                >
                    {{ emoji }}
                </HoverToolbarButton>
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
            <HoverToolbarButton
                class="pointer-coarse:hidden"
                aria-label="Add reaction"
            >
                <SmilePlus class="size-3.5" />
            </HoverToolbarButton>
        </EmojiPickerMenu>

        <template #menu-start>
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
        </template>
    </HoverToolbar>
</template>
