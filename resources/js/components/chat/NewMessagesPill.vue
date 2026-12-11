<script setup lang="ts">
import ScrollDownButton from '@/components/ScrollDownButton.vue';

defineProps<{
    visible: boolean;
    /** Messages received off-screen; 0 shows a plain "Jump to latest". */
    unseenCount: number;
}>();

defineEmits<{
    click: [];
}>();
</script>

<template>
    <ScrollDownButton
        :visible="visible"
        :highlighted="unseenCount > 0"
        class="absolute inset-x-0 bottom-3"
        @click="$emit('click')"
    >
        <template v-if="unseenCount > 0">
            {{ unseenCount }} new
            {{ unseenCount === 1 ? 'message' : 'messages' }}
        </template>
        <template v-else>Jump to latest</template>
    </ScrollDownButton>
</template>
