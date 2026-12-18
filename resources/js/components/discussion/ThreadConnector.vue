<script setup lang="ts">
/**
 * Curved line from a thread's spine into one reply, styled like the chat's
 * reply connector. Place it first in a `relative pl-6` reply wrapper, whose
 * entry is a `-mx-4 sm:-mx-6` DiscussionEntry so its avatar lands at the curve.
 */
defineProps<{
    /** Whether later replies follow, so the spine runs on past this one. */
    continues: boolean;
    /** Curve into a one-line target centred in an h-8 row instead of an avatar. */
    compact?: boolean;
}>();
</script>

<template>
    <span
        aria-hidden="true"
        class="pointer-events-none absolute top-0 left-0 z-[1] w-5 rounded-bl-lg border-b-2 border-l-2 border-muted-foreground/35"
        :class="compact ? 'h-[17px]' : 'h-7'"
    />
    <!-- Starts where the curve begins so the two translucent strokes barely overlap. -->
    <span
        v-if="continues"
        aria-hidden="true"
        class="pointer-events-none absolute bottom-0 left-0 z-[1] w-0.5 bg-muted-foreground/35"
        :class="compact ? 'top-2' : 'top-5'"
    />
</template>
