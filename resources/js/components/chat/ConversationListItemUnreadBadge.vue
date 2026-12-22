<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    count: number;
    muted: boolean;
}>();

const label = computed(() => (props.count > 99 ? '99+' : String(props.count)));
const toneClass = computed(() =>
    props.muted
        ? 'bg-muted-foreground/15 text-muted-foreground'
        : 'bg-primary text-primary-foreground',
);
</script>

<template>
    <span
        class="inline-flex h-4.5 min-w-4.5 shrink-0 items-center justify-center rounded-full px-1.5 text-[11px] leading-none font-semibold tabular-nums"
        :class="toneClass"
        :aria-label="`${count} unread messages`"
    >
        {{ label }}
    </span>
</template>
