<script setup lang="ts">
import EmojiPickerMenu from '@/components/chat/EmojiPickerMenu.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { COMPOSER_EMOJIS } from '@/lib/emojis';
import { Paperclip, SendHorizontal, Smile } from '@lucide/vue';
import { ref } from 'vue';

defineProps<{
    disabled: boolean;
    canAttach: boolean;
    hasContent: boolean;
    canSend: boolean;
    processing: boolean;
    /** Touch devices: Enter inserts a new line, only the button sends. */
    coarsePointer: boolean;
}>();

const emit = defineEmits<{
    attach: [files: File[]];
    emoji: [emoji: string];
    emojiCloseAutoFocus: [event: Event];
    send: [];
}>();

const fileInputRef = ref<HTMLInputElement | null>(null);

const handleFileSelect = (event: Event) => {
    const input = event.target as HTMLInputElement;

    if (input.files) {
        emit('attach', Array.from(input.files));
    }

    input.value = '';
};
</script>

<template>
    <div class="flex items-center gap-1 px-2 pb-2">
        <input
            ref="fileInputRef"
            type="file"
            multiple
            class="hidden"
            tabindex="-1"
            aria-hidden="true"
            @change="handleFileSelect"
        />

        <Tooltip>
            <TooltipTrigger as-child>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-8 rounded-lg text-muted-foreground hover:text-foreground"
                    aria-label="Attach files"
                    :disabled="disabled || !canAttach"
                    @click="fileInputRef?.click()"
                >
                    <Paperclip class="size-4" />
                </Button>
            </TooltipTrigger>
            <TooltipContent side="top">Attach files</TooltipContent>
        </Tooltip>

        <EmojiPickerMenu
            :emojis="COMPOSER_EMOJIS"
            tooltip="Emoji"
            heading="Emoji"
            side="top"
            align="start"
            large
            :item-label="(e) => `Insert ${e}`"
            @select="emit('emoji', $event)"
            @close-auto-focus="emit('emojiCloseAutoFocus', $event)"
        >
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="size-8 rounded-lg text-muted-foreground hover:text-foreground data-[state=open]:bg-accent data-[state=open]:text-foreground"
                aria-label="Insert emoji"
                :disabled="disabled"
            >
                <Smile class="size-4" />
            </Button>
        </EmojiPickerMenu>

        <p
            class="ml-auto hidden pr-2 text-xs text-muted-foreground/80 select-none sm:block"
        >
            <template v-if="coarsePointer">
                <kbd class="font-sans font-medium">Enter</kbd> for a new line
                <span aria-hidden="true">·</span>
                Tap send to send
            </template>
            <template v-else>
                <kbd class="font-sans font-medium">Enter</kbd> to send
                <span aria-hidden="true">·</span>
                <kbd class="font-sans font-medium">Shift + Enter</kbd>
                for a new line
            </template>
        </p>

        <Tooltip>
            <TooltipTrigger as-child>
                <Button
                    type="button"
                    size="icon"
                    class="ml-auto size-8 shrink-0 rounded-lg transition-all sm:ml-0"
                    :class="{
                        'bg-muted text-muted-foreground shadow-none hover:bg-muted':
                            !hasContent,
                    }"
                    :disabled="!canSend"
                    :aria-label="processing ? 'Sending…' : 'Send message'"
                    @click="emit('send')"
                >
                    <Spinner v-if="processing" />
                    <SendHorizontal v-else class="size-4" />
                </Button>
            </TooltipTrigger>
            <TooltipContent side="top">Send message</TooltipContent>
        </Tooltip>
    </div>
</template>
