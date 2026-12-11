<script setup lang="ts">
import ConversationActionsMenu from '@/components/chat/ConversationActionsMenu.vue';
import ConversationAvatar from '@/components/chat/ConversationAvatar.vue';
import ConversationMembersMenu from '@/components/chat/ConversationMembersMenu.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useConversationMeta } from '@/composables/chat/useConversationMeta';
import { index as chatIndex } from '@/routes/chat';
import type { ChatConversation, ChatUser } from '@/types/chat';
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';

const props = defineProps<{
    conversation: ChatConversation;
    /** Candidates for the add-members dialog. */
    users: ChatUser[];
}>();

const { isChannel, isDirect, displayTitle, memberCountLabel } =
    useConversationMeta(() => props.conversation);
</script>

<template>
    <header
        class="flex h-14 shrink-0 items-center gap-3 border-b border-border px-4 sm:px-6"
    >
        <!-- Mobile list/detail: back to the conversation list -->
        <Tooltip>
            <TooltipTrigger as-child>
                <Button
                    variant="ghost"
                    size="icon"
                    class="-ml-2 size-8 shrink-0 text-muted-foreground md:hidden"
                    as-child
                >
                    <Link
                        :href="chatIndex()"
                        aria-label="Back to conversations"
                    >
                        <ArrowLeft class="size-4" />
                    </Link>
                </Button>
            </TooltipTrigger>
            <TooltipContent side="bottom">Back to conversations</TooltipContent>
        </Tooltip>

        <ConversationAvatar :conversation="conversation" />

        <div class="min-w-0 flex-1">
            <div class="flex min-w-0 items-center gap-2">
                <h1
                    class="truncate text-sm leading-tight font-semibold text-foreground"
                >
                    {{ displayTitle }}
                </h1>
                <Badge
                    v-if="isChannel && conversation.team"
                    variant="secondary"
                    class="hidden font-normal sm:inline-flex"
                >
                    {{ conversation.team.name }}
                </Badge>
            </div>
            <p class="truncate text-xs leading-tight text-muted-foreground">
                <template v-if="conversation.description">
                    {{ conversation.description }}
                </template>
                <template v-else-if="isDirect"> Direct message </template>
                <template v-else>{{ memberCountLabel }}</template>
            </p>
        </div>

        <div class="flex shrink-0 items-center gap-1">
            <template v-if="!isDirect">
                <ConversationMembersMenu :conversation="conversation" />
                <ConversationActionsMenu
                    :conversation="conversation"
                    :users="users"
                />
            </template>
        </div>
    </header>
</template>
