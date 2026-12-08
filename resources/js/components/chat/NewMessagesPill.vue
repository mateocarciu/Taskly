<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { ArrowDown } from '@lucide/vue';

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
    <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="translate-y-2 opacity-0"
        leave-active-class="transition duration-150 ease-in"
        leave-to-class="translate-y-2 opacity-0"
    >
        <div
            v-if="visible"
            class="pointer-events-none absolute inset-x-0 bottom-3 flex justify-center"
        >
            <Button
                size="sm"
                :variant="unseenCount > 0 ? 'default' : 'secondary'"
                class="pointer-events-auto h-8 gap-1.5 rounded-full px-3.5 text-xs shadow-lg"
                @click="$emit('click')"
            >
                <ArrowDown class="size-3.5" />
                <template v-if="unseenCount > 0">
                    {{ unseenCount }} new
                    {{ unseenCount === 1 ? 'message' : 'messages' }}
                </template>
                <template v-else>Jump to latest</template>
            </Button>
        </div>
    </Transition>
</template>
