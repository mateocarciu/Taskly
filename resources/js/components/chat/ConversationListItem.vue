<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    formatChatFullDateTime,
    formatChatListTimestamp,
} from '@/composables/useDateFormatter';
import { useInitials } from '@/composables/useInitials';
import { useToday } from '@/composables/useToday';
import { attachmentSummary, stripChatFormatting } from '@/lib/chatText';
import { cn } from '@/lib/utils';
import { show } from '@/routes/chat';
import type { ChatConversation } from '@/types/chat';
import { Link } from '@inertiajs/vue3';
import { BellOff, Hash, Lock } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    conversation: ChatConversation;
    active: boolean;
    currentUserId: number | undefined;
}>();

const emit = defineEmits<{
    select: [conversationId: number];
}>();

const { getInitials } = useInitials();
const today = useToday();

// The open conversation is being read right now, so it never shows a badge.
const unread = computed(() =>
    props.active ? 0 : (props.conversation.unread_count ?? 0),
);
const hasUnread = computed(() => unread.value > 0);
const unreadLabel = computed(() =>
    unread.value > 99 ? '99+' : String(unread.value),
);

const otherParticipants = computed(() =>
    props.conversation.participants.filter(
        (participant) => participant.id !== props.currentUserId,
    ),
);

const displayName = computed(() => {
    const { conversation } = props;

    if (conversation.type === 'direct') {
        return (
            otherParticipants.value[0]?.name ??
            conversation.name ??
            'Unknown user'
        );
    }

    if (conversation.name) return conversation.name;

    return (
        otherParticipants.value
            .map((participant) => participant.name.split(' ')[0])
            .join(', ') || 'Untitled group'
    );
});

const groupAvatars = computed(() => otherParticipants.value.slice(0, 2));

const snippet = computed(() => {
    const message = props.conversation.latest_message;
    if (!message) return 'No messages yet';

    if (message.deleted_at) return 'Message deleted';
    if (message.type === 'system') return stripChatFormatting(message.body);

    const text = stripChatFormatting(message.body);
    const attachmentCount = message.attachments?.length ?? 0;
    const content =
        text ||
        (attachmentCount > 0
            ? `Sent ${attachmentCount > 1 ? attachmentSummary(attachmentCount) : 'an attachment'}`
            : '');

    if (message.user?.id === props.currentUserId) return `You: ${content}`;
    if (props.conversation.type === 'group' && message.user?.name) {
        return `${message.user.name.split(' ')[0]}: ${content}`;
    }

    return content;
});

const timestamp = computed(() =>
    formatChatListTimestamp(
        props.conversation.latest_message?.created_at ?? null,
        today.value,
    ),
);

const fullTimestamp = computed(() =>
    formatChatFullDateTime(
        props.conversation.latest_message?.created_at ?? null,
    ),
);
</script>

<template>
    <Link
        :href="show(conversation.id)"
        preserve-scroll
        :aria-current="active ? 'page' : undefined"
        :class="
            cn(
                'group/item relative flex w-full items-center gap-2.5 rounded-md px-2 text-sm transition-colors outline-none focus-visible:ring-2 focus-visible:ring-sidebar-ring',
                conversation.type === 'channel' ? 'h-8' : 'py-1.5',
                active
                    ? 'bg-sidebar-accent font-medium text-sidebar-accent-foreground'
                    : 'text-muted-foreground hover:bg-sidebar-accent/60 hover:text-sidebar-accent-foreground',
                hasUnread && 'text-sidebar-foreground',
            )
        "
        @click="emit('select', conversation.id)"
    >
        <span
            v-if="active"
            class="absolute top-1/2 -left-2 h-5 w-1 -translate-y-1/2 rounded-r-full bg-primary"
            aria-hidden="true"
        />

        <template v-if="conversation.type === 'channel'">
            <Lock
                v-if="conversation.is_private"
                class="size-4 shrink-0 opacity-70"
                aria-label="Private channel"
            />
            <Hash v-else class="size-4 shrink-0 opacity-70" />
        </template>

        <Avatar
            v-else-if="conversation.type === 'direct'"
            class="size-8 border border-sidebar-border"
        >
            <AvatarFallback
                class="bg-primary/10 text-[11px] font-semibold text-primary"
            >
                {{ getInitials(displayName) }}
            </AvatarFallback>
        </Avatar>

        <div v-else class="relative size-8 shrink-0" aria-hidden="true">
            <template v-if="groupAvatars.length > 1">
                <Avatar
                    class="absolute top-0 left-0 size-6 border-2 border-sidebar"
                >
                    <AvatarFallback
                        class="bg-muted text-[9px] font-semibold text-muted-foreground"
                    >
                        {{ getInitials(groupAvatars[0].name) }}
                    </AvatarFallback>
                </Avatar>
                <Avatar
                    class="absolute right-0 bottom-0 size-6 border-2 border-sidebar"
                >
                    <AvatarFallback
                        class="bg-primary/15 text-[9px] font-semibold text-primary"
                    >
                        {{ getInitials(groupAvatars[1].name) }}
                    </AvatarFallback>
                </Avatar>
            </template>
            <Avatar v-else class="size-8 border border-sidebar-border">
                <AvatarFallback
                    class="bg-muted text-[11px] font-semibold text-muted-foreground"
                >
                    {{ getInitials(displayName) }}
                </AvatarFallback>
            </Avatar>
        </div>

        <span v-if="conversation.type === 'channel'" class="min-w-0 flex-1">
            <span
                class="block truncate"
                :class="hasUnread && 'font-semibold text-sidebar-foreground'"
            >
                {{ conversation.name }}
            </span>
        </span>

        <span v-else class="min-w-0 flex-1">
            <span class="flex items-baseline gap-2">
                <span
                    class="min-w-0 flex-1 truncate"
                    :class="
                        hasUnread
                            ? 'font-semibold text-sidebar-foreground'
                            : active
                              ? 'font-medium'
                              : 'font-medium text-sidebar-foreground/85'
                    "
                >
                    {{ displayName }}
                </span>
                <Tooltip v-if="timestamp">
                    <TooltipTrigger as-child>
                        <time
                            :datetime="conversation.latest_message?.created_at"
                            class="shrink-0 text-[11px] font-normal text-muted-foreground tabular-nums"
                            :class="hasUnread && 'font-medium text-primary'"
                        >
                            {{ timestamp }}
                        </time>
                    </TooltipTrigger>
                    <TooltipContent side="right">
                        {{ fullTimestamp }}
                    </TooltipContent>
                </Tooltip>
            </span>
            <span
                class="mt-0.5 block truncate text-xs font-normal"
                :class="
                    hasUnread
                        ? 'text-sidebar-foreground/80'
                        : 'text-muted-foreground'
                "
            >
                {{ snippet }}
            </span>
        </span>

        <BellOff
            v-if="conversation.is_muted"
            class="size-3.5 shrink-0 text-muted-foreground/70"
            aria-label="Muted"
        />
        <span
            v-if="hasUnread"
            class="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1.5 text-[11px] leading-none font-semibold tabular-nums"
            :class="
                conversation.is_muted
                    ? 'bg-muted text-muted-foreground'
                    : 'bg-primary text-primary-foreground'
            "
            :aria-label="`${unread} unread messages`"
        >
            {{ unreadLabel }}
        </span>
    </Link>
</template>
