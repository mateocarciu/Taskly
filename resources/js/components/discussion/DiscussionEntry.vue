<script setup lang="ts">
/**
 * Row layout shared by chat messages and task comments. Its horizontal padding
 * is what the HoverToolbar in the `toolbar` slot is offset against.
 */
defineProps<{
    editing?: boolean;
}>();
</script>

<template>
    <div class="group/msg relative px-4 transition-colors duration-200 sm:px-6">
        <slot name="before" />

        <div class="flex items-start gap-3">
            <slot name="gutter" />

            <!-- On touch screens the compact actions button sits top-right; keep content clear of it. -->
            <div
                class="min-w-0 flex-1"
                :class="{ 'pointer-coarse:pr-7': !editing }"
            >
                <slot />
            </div>
        </div>

        <slot name="toolbar" />
    </div>
</template>
