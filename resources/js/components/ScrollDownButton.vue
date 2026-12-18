<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { ArrowDown } from '@lucide/vue';

defineOptions({ inheritAttrs: false });

withDefaults(
    defineProps<{
        visible: boolean;
        highlighted?: boolean;
    }>(),
    { highlighted: false },
);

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
            v-bind="$attrs"
            class="pointer-events-none flex justify-center"
        >
            <Button
                size="sm"
                :variant="highlighted ? 'default' : 'secondary'"
                class="pointer-events-auto h-8 gap-1.5 rounded-full px-3.5 text-xs shadow-lg"
                @click="$emit('click')"
            >
                <ArrowDown class="size-3.5" />
                <slot />
            </Button>
        </div>
    </Transition>
</template>
