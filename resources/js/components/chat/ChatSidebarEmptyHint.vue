<script setup lang="ts">
defineProps<{
    message: string;
    actionLabel?: string;
}>();

defineEmits<{
    action: [];
}>();
</script>

<template>
    <p class="px-2 py-1.5 text-xs text-muted-foreground">
        {{ message }}
        <button
            v-if="actionLabel"
            type="button"
            class="font-medium text-primary underline-offset-4 hover:underline focus-visible:underline focus-visible:outline-none"
            @click="$emit('action')"
        >
            {{ actionLabel }}
        </button>
    </p>
</template>
