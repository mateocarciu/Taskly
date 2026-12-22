<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatBytes } from '@/lib/utils';
import type { ChatAttachment } from '@/types/chat';
import { Download } from '@lucide/vue';

/** Full-size preview of an image attachment; `null` keeps it closed. */
const attachment = defineModel<ChatAttachment | null>({ required: true });
</script>

<template>
    <Dialog
        :open="attachment !== null"
        @update:open="if (!$event) attachment = null;"
    >
        <DialogContent class="max-w-4xl overflow-hidden p-0">
            <DialogHeader class="border-b border-border px-4 py-3">
                <div class="flex items-center justify-between pr-8">
                    <div class="min-w-0">
                        <DialogTitle class="truncate text-sm">
                            {{ attachment?.filename }}
                        </DialogTitle>
                        <DialogDescription v-if="attachment" class="text-xs">
                            {{ formatBytes(attachment.size) }}
                        </DialogDescription>
                    </div>
                    <Button
                        v-if="attachment"
                        as="a"
                        :href="attachment.url"
                        :download="attachment.filename"
                        variant="outline"
                        size="sm"
                    >
                        <Download class="mr-1.5 size-3.5" />
                        Download
                    </Button>
                </div>
            </DialogHeader>
            <div
                v-if="attachment"
                class="flex max-h-[78vh] items-center justify-center bg-muted/20 p-4"
            >
                <img
                    :src="attachment.url"
                    :alt="attachment.filename"
                    class="max-h-[72vh] w-auto rounded-md object-contain"
                />
            </div>
        </DialogContent>
    </Dialog>
</template>
