<script setup lang="ts">
import { conversationModes } from '@/components/chat/new-conversation/conversationForm';
import type { ConversationMode } from '@/types/chat';
import { useElementSize } from '@vueuse/core';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    mode: ConversationMode;
}>();

defineEmits<{
    entered: [];
}>();

const content = ref<HTMLElement | null>(null);
const { height } = useElementSize(content, undefined, { box: 'border-box' });

const wrapperStyle = computed(() =>
    height.value > 0 ? { height: `${height.value}px` } : undefined,
);

const isForward = ref(true);

const modeIndex = (mode: ConversationMode) =>
    conversationModes.findIndex(({ value }) => value === mode);

watch(
    () => props.mode,
    (next, previous) => {
        isForward.value = modeIndex(next) >= modeIndex(previous);
    },
);

const enterFromClass = computed(() =>
    isForward.value
        ? 'opacity-0 motion-safe:translate-x-3'
        : 'opacity-0 motion-safe:-translate-x-3',
);

const leaveToClass = computed(() =>
    isForward.value
        ? 'opacity-0 motion-safe:-translate-x-3'
        : 'opacity-0 motion-safe:translate-x-3',
);
</script>

<template>
    <div
        class="-m-1 overflow-hidden transition-[height] duration-300 ease-in-out motion-reduce:transition-none"
        :style="wrapperStyle"
    >
        <div ref="content" class="p-1">
            <Transition
                mode="out-in"
                enter-active-class="transition duration-200 ease-out"
                :enter-from-class="enterFromClass"
                leave-active-class="transition duration-100 ease-in"
                :leave-to-class="leaveToClass"
                @after-enter="$emit('entered')"
            >
                <div :key="mode" class="space-y-5">
                    <slot />

                    <Transition
                        enter-active-class="transition-opacity duration-200 ease-out"
                        enter-from-class="opacity-0"
                        leave-active-class="transition-opacity duration-150 ease-in"
                        leave-to-class="opacity-0"
                    >
                        <slot name="after" />
                    </Transition>
                </div>
            </Transition>
        </div>
    </div>
</template>
