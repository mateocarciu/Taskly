<script setup lang="ts">
import {
    MAX_FILES,
    MAX_FILE_SIZE_MB,
} from '@/composables/chat/composer/useComposerAttachments';
import { Upload } from '@lucide/vue';
</script>

<template>
    <div
        class="pointer-events-none absolute inset-0 z-10 flex flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-primary bg-background/90 text-sm backdrop-blur-sm"
    >
        <Upload class="size-5 text-primary" aria-hidden="true" />
        <span class="font-medium">Drop files to attach</span>
        <span class="text-xs text-muted-foreground">
            Up to {{ MAX_FILES }} files, {{ MAX_FILE_SIZE_MB }} MB each
        </span>
    </div>
</template>
