<script setup lang="ts">
import ImageLightbox from '@/components/chat/message/ImageLightbox.vue';
import { formatBytes } from '@/lib/utils';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { ChatAttachment } from '@/types/chat';
import { Download, FileText } from '@lucide/vue';
import { ref } from 'vue';

defineProps<{
    attachments: ChatAttachment[];
}>();

const previewAttachment = ref<ChatAttachment | null>(null);

const isImageAttachment = (attachment: ChatAttachment): boolean =>
    attachment.mime_type.startsWith('image/');
</script>

<template>
    <div class="mt-2 flex flex-wrap gap-2">
        <template v-for="attachment in attachments" :key="attachment.id">
            <div
                v-if="isImageAttachment(attachment)"
                class="group/img relative max-w-xs overflow-hidden rounded-lg border border-border bg-muted/20 shadow-2xs sm:max-w-sm"
            >
                <button
                    type="button"
                    class="block cursor-zoom-in rounded-lg outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
                    :aria-label="`Preview ${attachment.filename}`"
                    @click="previewAttachment = attachment"
                >
                    <img
                        :src="attachment.url"
                        :alt="attachment.filename"
                        class="max-h-64 w-auto object-cover transition-transform duration-200 group-hover/img:scale-[1.01]"
                        loading="lazy"
                    />
                </button>
                <Tooltip>
                    <TooltipTrigger as-child>
                        <a
                            :href="attachment.url"
                            :download="attachment.filename"
                            class="absolute top-2 right-2 flex size-7 items-center justify-center rounded-md border border-border bg-background/90 text-muted-foreground opacity-0 shadow-xs transition-opacity outline-none group-focus-within/img:opacity-100 group-hover/img:opacity-100 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring pointer-coarse:opacity-100"
                            :aria-label="`Download ${attachment.filename}`"
                            @click.stop
                        >
                            <Download class="size-3.5" />
                        </a>
                    </TooltipTrigger>
                    <TooltipContent>Download image</TooltipContent>
                </Tooltip>
            </div>

            <a
                v-else
                :href="attachment.url"
                :download="attachment.filename"
                class="flex max-w-xs items-center gap-2.5 rounded-lg border border-border bg-card px-3 py-2 text-xs transition-colors outline-none hover:border-primary/30 hover:bg-accent/60 focus-visible:ring-2 focus-visible:ring-ring"
            >
                <div
                    class="flex size-8 shrink-0 items-center justify-center rounded-md bg-primary/10 text-primary"
                >
                    <FileText class="size-4" />
                </div>
                <div class="min-w-0 flex-1">
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <p class="truncate font-medium text-foreground">
                                {{ attachment.filename }}
                            </p>
                        </TooltipTrigger>
                        <TooltipContent>
                            {{ attachment.filename }}
                        </TooltipContent>
                    </Tooltip>
                    <p class="text-[11px] text-muted-foreground">
                        {{ formatBytes(attachment.size) }}
                    </p>
                </div>
                <Download class="size-4 shrink-0 text-muted-foreground" />
            </a>
        </template>
    </div>

    <ImageLightbox v-model="previewAttachment" />
</template>
