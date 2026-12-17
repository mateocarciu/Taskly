<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import { stripChatFormatting } from '@/lib/chatText';
import { authorName } from '@/lib/users';
import type { ReplyReference } from '@/types/chat';
import { Paperclip, UserX } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    replyTo: ReplyReference;
}>();

const emit = defineEmits<{
    jump: [messageId: number];
}>();

const { getInitials } = useInitials();

const replySnippet = computed(() => stripChatFormatting(props.replyTo.body));
const replyAuthor = computed(() => authorName(props.replyTo.user));
</script>

<template>
    <div class="mb-1 flex items-end gap-1.5 pl-4 text-xs text-muted-foreground">
        <div
            class="mb-1 h-2.5 w-4 shrink-0 rounded-tl-md border-t-2 border-l-2 border-muted-foreground/35"
        />
        <button
            type="button"
            class="flex min-w-0 items-center gap-1.5 rounded px-1 py-0.5 text-left transition-colors outline-none hover:bg-accent/70 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
            @click="emit('jump', replyTo.id)"
        >
            <template v-if="!replyTo.deleted">
                <Avatar class="size-4 shrink-0">
                    <AvatarFallback
                        v-if="!replyTo.user"
                        class="bg-muted text-muted-foreground"
                    >
                        <UserX class="size-2.5" />
                    </AvatarFallback>
                    <AvatarFallback
                        v-else
                        class="bg-primary/15 text-[8px] font-bold text-primary"
                    >
                        {{ getInitials(replyAuthor) }}
                    </AvatarFallback>
                </Avatar>
                <span class="shrink-0 font-semibold text-foreground/85">
                    @{{ replyAuthor }}
                </span>
            </template>
            <span
                v-if="replyTo.deleted"
                class="truncate text-muted-foreground/80 italic"
            >
                Original message was deleted
            </span>
            <span
                v-else-if="replySnippet"
                class="truncate text-muted-foreground"
            >
                {{ replySnippet }}
            </span>
            <span
                v-else-if="replyTo.has_attachments"
                class="flex items-center gap-1 truncate text-muted-foreground italic"
            >
                <Paperclip class="size-3 shrink-0" />
                Click to see attachment
            </span>
            <span v-else class="truncate text-muted-foreground italic">
                Click to see message
            </span>
        </button>
    </div>
</template>
