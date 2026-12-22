<script setup lang="ts">
defineProps<{
    label: string;
    /** ISO date of the day, for the `<time>` element. */
    date: string;
}>();
</script>

<template>
    <div
        role="separator"
        :aria-label="label"
        class="my-3 flex items-center gap-3 px-4 sm:px-6"
    >
        <div class="h-px flex-1 bg-border" />
        <time
            :datetime="date"
            class="text-[11px] font-semibold text-muted-foreground"
        >
            {{ label }}
        </time>
        <div class="h-px flex-1 bg-border" />
    </div>
</template>
