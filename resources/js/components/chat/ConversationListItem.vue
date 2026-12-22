<script setup lang="ts">
import ConversationListItemIcon from '@/components/chat/ConversationListItemIcon.vue';
import ConversationListItemSnippet from '@/components/chat/ConversationListItemSnippet.vue';
import ConversationListItemUnreadBadge from '@/components/chat/ConversationListItemUnreadBadge.vue';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    formatChatFullDateTime,
    formatChatListTimestamp,
} from '@/composables/useDateFormatter';
import { useToday } from '@/composables/useToday';
import { untitledGroupName } from '@/lib/chatText';
import { cn } from '@/lib/utils';
import { show } from '@/routes/chat';
import type { ChatConversation } from '@/types/chat';
import { Link } from '@inertiajs/vue3';
import { BellOff } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    conversation: ChatConversation;
    active: boolean;
    currentUserId: number | undefined;
}>();

const emit = defineEmits<{
    select: [conversationId: number];
}>();

const today = useToday();

const isChannel = computed(() => props.conversation.type === 'channel');
const latestMessage = computed(() => props.conversation.latest_message);

// The open conversation is being read right now, so it never shows a badge.
const unread = computed(() =>
    props.active ? 0 : (props.conversation.unread_count ?? 0),
);
const hasUnread = computed(() => unread.value > 0);
const isMuted = computed(() => props.conversation.is_muted ?? false);
// A muted conversation keeps a quiet count, but its row never stands out.
const isHighlighted = computed(() => hasUnread.value && !isMuted.value);
// The open conversation stays fully readable even when muted.
const isDimmed = computed(() => isMuted.value && !props.active);

const otherParticipants = computed(() =>
    props.conversation.participant_preview.filter(
        (participant) => participant.id !== props.currentUserId,
    ),
);

const peer = computed(() =>
    props.conversation.type === 'direct'
        ? otherParticipants.value[0]
        : undefined,
);

const displayName = computed(() => {
    const { conversation } = props;

    if (conversation.type === 'direct') {
        return peer.value?.name ?? conversation.name ?? 'Unknown user';
    }

    if (conversation.name) return conversation.name;

    return untitledGroupName(
        otherParticipants.value.map(
            (participant) => participant.name.split(' ')[0],
        ),
        conversation.participant_count - 1,
        'Untitled group',
    );
});

const sentAt = computed(() => latestMessage.value?.created_at ?? null);
const timestamp = computed(() =>
    formatChatListTimestamp(sentAt.value, today.value),
);
const fullTimestamp = computed(() => formatChatFullDateTime(sentAt.value));

const rowClass = computed(() =>
    cn(
        'group/item relative flex w-full items-center gap-2.5 rounded-md px-2 text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-sidebar-ring',
        isChannel.value ? 'h-8' : 'py-1.5',
        props.active
            ? 'bg-sidebar-accent font-medium text-sidebar-accent-foreground'
            : 'text-muted-foreground hover:bg-sidebar-accent/60 hover:text-sidebar-accent-foreground',
        isHighlighted.value && 'text-sidebar-foreground',
    ),
);

const channelNameClass = computed(() => {
    if (isHighlighted.value) return 'font-semibold text-sidebar-foreground';

    return isDimmed.value ? 'text-muted-foreground/70' : '';
});

const nameClass = computed(() => {
    if (isHighlighted.value) return 'font-semibold text-sidebar-foreground';
    if (props.active) return 'font-medium';

    return isDimmed.value
        ? 'font-medium text-muted-foreground'
        : 'font-medium text-sidebar-foreground/85';
});
</script>

<template>
    <Link
        :href="show(conversation.id)"
        preserve-scroll
        :aria-current="active ? 'page' : undefined"
        :class="rowClass"
        @click="emit('select', conversation.id)"
    >
        <span
            v-if="active"
            class="absolute top-1/2 -left-2 h-5 w-1 -translate-y-1/2 rounded-r-full bg-primary"
            aria-hidden="true"
        />

        <span
            class="flex shrink-0 transition-opacity"
            :class="isDimmed && 'opacity-50'"
        >
            <ConversationListItemIcon
                :conversation="conversation"
                :other-participants="otherParticipants"
                :display-name="displayName"
                :active="active"
            />
        </span>

        <template v-if="isChannel">
            <span class="flex min-w-0 flex-1 items-center gap-1.5">
                <span class="truncate" :class="channelNameClass">
                    {{ conversation.name }}
                </span>
                <BellOff
                    v-if="isMuted"
                    class="size-3 shrink-0 text-muted-foreground/70"
                    aria-label="Muted"
                />
            </span>
            <ConversationListItemUnreadBadge
                v-if="hasUnread"
                :count="unread"
                :muted="isMuted"
            />
        </template>

        <span v-else class="min-w-0 flex-1">
            <span class="flex items-baseline gap-2">
                <span class="flex min-w-0 flex-1 items-center gap-1.5">
                    <span class="truncate" :class="nameClass">
                        {{ displayName }}
                    </span>
                    <BellOff
                        v-if="isMuted"
                        class="size-3 shrink-0 text-muted-foreground/70"
                        aria-label="Muted"
                    />
                </span>
                <Tooltip v-if="timestamp">
                    <TooltipTrigger as-child>
                        <time
                            :datetime="latestMessage?.created_at"
                            class="shrink-0 text-[11px] font-normal text-muted-foreground tabular-nums"
                            :class="isHighlighted && 'font-medium text-primary'"
                        >
                            {{ timestamp }}
                        </time>
                    </TooltipTrigger>
                    <TooltipContent side="right">
                        {{ fullTimestamp }}
                    </TooltipContent>
                </Tooltip>
            </span>
            <ConversationListItemSnippet
                :conversation="conversation"
                :current-user-id="currentUserId"
                :peer="peer"
                :unread="unread"
                :highlighted="isHighlighted"
                :dimmed="isDimmed"
            />
        </span>
    </Link>
</template>
