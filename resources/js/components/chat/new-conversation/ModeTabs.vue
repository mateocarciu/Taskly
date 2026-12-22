<script setup lang="ts">
import type { ConversationMode } from '@/types/chat';
import { conversationModes } from '@/components/chat/new-conversation/conversationForm';
import { useChatPermissions } from '@/composables/chat/useChatPermissions';
import { computed } from 'vue';

const props = defineProps<{
    modelValue: ConversationMode;
}>();

// Emits instead of writing a model directly: the parent decides how a mode switch
// affects the rest of the form.
defineEmits<{
    select: [mode: ConversationMode];
}>();

const { canCreateChannels } = useChatPermissions();

const modes = computed(() =>
    canCreateChannels.value
        ? conversationModes
        : conversationModes.filter((mode) => mode.value !== 'channel'),
);

const gridClass = computed(() =>
    modes.value.length === 3 ? 'grid-cols-3' : 'grid-cols-2',
);

const indicatorStyle = computed(() => {
    const count = modes.value.length;
    const index = Math.max(
        modes.value.findIndex(({ value }) => value === props.modelValue),
        0,
    );

    return {
        width: `calc((100% - 0.5rem - ${count - 1} * 0.25rem) / ${count})`,
        transform: `translateX(calc(${index} * (100% + 0.25rem)))`,
    };
});

const tabClass = (mode: ConversationMode) =>
    props.modelValue === mode
        ? 'text-foreground'
        : 'text-muted-foreground hover:text-foreground';
</script>

<template>
    <div
        role="tablist"
        aria-label="Conversation type"
        class="relative grid gap-1 rounded-lg bg-muted p-1"
        :class="gridClass"
    >
        <span
            aria-hidden="true"
            class="absolute inset-y-1 left-1 rounded-md bg-background shadow-sm transition-transform duration-300 ease-in-out motion-reduce:transition-none"
            :style="indicatorStyle"
        />
        <button
            v-for="mode in modes"
            :key="mode.value"
            type="button"
            role="tab"
            :aria-selected="modelValue === mode.value"
            class="relative inline-flex h-8 items-center justify-center gap-1.5 rounded-md px-2 text-xs font-medium transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
            :class="tabClass(mode.value)"
            @click="$emit('select', mode.value)"
        >
            <component :is="mode.icon" class="size-3.5" />
            {{ mode.label }}
        </button>
    </div>
</template>
