<script setup lang="ts">
import EmojiPickerMenu from '@/components/chat/EmojiPickerMenu.vue';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { REACTION_EMOJIS } from '@/lib/emojis';
import type { ReactionGroup } from '@/types/chat';
import { SmilePlus } from '@lucide/vue';
import { ref } from 'vue';

const props = defineProps<{
    reactions: ReactionGroup[];
    reactedEmojis: string[];
    currentUserId?: number;
}>();

const emit = defineEmits<{
    toggle: [emoji: string];
}>();

const isPickerOpen = ref(false);

const reactionTooltip = (reaction: ReactionGroup): string => {
    const names = reaction.users.map((u) =>
        u.id === props.currentUserId ? 'You' : u.name,
    );
    if (names.length === 0) return reaction.emoji;
    if (names.length <= 3)
        return `${names.join(', ')} reacted with ${reaction.emoji}`;
    return `${names.slice(0, 3).join(', ')} and ${names.length - 3} more`;
};

const reactionLabel = (reaction: ReactionGroup): string =>
    `${reaction.emoji} ${reaction.count} ${reaction.count === 1 ? 'reaction' : 'reactions'}`;

const toggle = (emoji: string) => {
    isPickerOpen.value = false;
    emit('toggle', emoji);
};
</script>

<template>
    <div class="mt-1.5 flex flex-wrap items-center gap-1">
        <Tooltip v-for="reaction in reactions" :key="reaction.emoji">
            <TooltipTrigger as-child>
                <button
                    type="button"
                    class="inline-flex h-6 items-center gap-1 rounded-md border px-2 text-xs transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring pointer-coarse:h-7"
                    :class="
                        reactedEmojis.includes(reaction.emoji)
                            ? 'border-primary/40 bg-primary/12 font-semibold text-foreground'
                            : 'border-border/70 bg-muted/40 text-muted-foreground hover:border-border hover:bg-muted'
                    "
                    :aria-pressed="reactedEmojis.includes(reaction.emoji)"
                    :aria-label="reactionLabel(reaction)"
                    @click="toggle(reaction.emoji)"
                >
                    <span class="text-[13px] leading-none" aria-hidden="true">{{
                        reaction.emoji
                    }}</span>
                    <span class="text-[11px] tabular-nums" aria-hidden="true">{{
                        reaction.count
                    }}</span>
                </button>
            </TooltipTrigger>
            <TooltipContent side="top">
                {{ reactionTooltip(reaction) }}
            </TooltipContent>
        </Tooltip>

        <EmojiPickerMenu
            v-model:open="isPickerOpen"
            :emojis="REACTION_EMOJIS"
            tooltip="Add reaction"
            :item-label="(emoji) => `React with ${emoji}`"
            @select="toggle"
        >
            <button
                type="button"
                class="inline-flex size-6 items-center justify-center rounded-md border border-transparent text-muted-foreground opacity-0 transition-all outline-none group-focus-within/msg:opacity-100 group-hover/msg:opacity-100 hover:border-border hover:bg-muted hover:text-foreground focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-ring pointer-coarse:size-7 pointer-coarse:opacity-100"
                :class="{ 'opacity-100': isPickerOpen }"
                aria-label="Add reaction"
            >
                <SmilePlus class="size-3.5" />
            </button>
        </EmojiPickerMenu>
    </div>
</template>
