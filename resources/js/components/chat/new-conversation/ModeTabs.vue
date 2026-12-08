<script setup lang="ts">
import type { ConversationMode } from '@/types/chat';
import { conversationModes } from '@/components/chat/new-conversation/conversationForm';

defineProps<{
    modelValue: ConversationMode;
}>();

// Emits instead of writing a model directly: the parent decides how a mode switch
// affects the rest of the form.
defineEmits<{
    select: [mode: ConversationMode];
}>();
</script>

<template>
    <div
        role="tablist"
        aria-label="Conversation type"
        class="grid grid-cols-3 gap-1 rounded-lg bg-muted p-1"
    >
        <button
            v-for="mode in conversationModes"
            :key="mode.value"
            type="button"
            role="tab"
            :aria-selected="modelValue === mode.value"
            class="inline-flex h-8 items-center justify-center gap-1.5 rounded-md px-2 text-xs font-medium transition-all outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
            :class="
                modelValue === mode.value
                    ? 'bg-background text-foreground shadow-sm'
                    : 'text-muted-foreground hover:text-foreground'
            "
            @click="$emit('select', mode.value)"
        >
            <component :is="mode.icon" class="size-3.5" />
            {{ mode.label }}
        </button>
    </div>
</template>
