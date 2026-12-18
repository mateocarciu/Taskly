<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';

interface Props {
    class?: HTMLAttributes['class'];
    online?: boolean;
    size?: 'sm' | 'lg';
}

const props = withDefaults(defineProps<Props>(), {
    class: undefined,
    online: true,
    size: 'sm',
});

const sizeClasses = {
    sm: '-right-px -bottom-px size-2.5 ring-2',
    lg: 'right-0.5 bottom-0.5 size-4 ring-[3px]',
} as const;

const dotClass = computed(() =>
    cn(
        'pointer-events-none absolute rounded-full transition-[background-color,box-shadow]',
        sizeClasses[props.size],
        props.online ? 'bg-emerald-500' : 'bg-muted-foreground/60',
        props.class,
    ),
);
</script>

<template>
    <span
        role="img"
        :aria-label="online ? 'Online' : 'Offline'"
        :class="dotClass"
    />
</template>
