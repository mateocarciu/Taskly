<script setup lang="ts">
import ConversationAvatar from '@/components/chat/ConversationAvatar.vue';
import { useConversationMeta } from '@/composables/chat/useConversationMeta';
import { formatChatDayDivider } from '@/composables/useDateFormatter';
import type { ChatConversation } from '@/types/chat';
import { computed } from 'vue';

const props = defineProps<{
    conversation: ChatConversation;
}>();

const {
    isChannel,
    isDirect,
    conversationTitle,
    displayTitle,
    otherParticipants,
    otherCount,
} = useConversationMeta(() => props.conversation);

const createdOnLabel = computed(() =>
    formatChatDayDivider(props.conversation.created_at),
);

const groupMembersSentence = computed(() => {
    const names = otherParticipants.value.map((user) => user.name);
    const rest = otherCount.value - names.length;

    if (rest > 0) {
        return `${names.join(', ')} and ${rest} ${rest === 1 ? 'other' : 'others'}`;
    }
    if (names.length <= 1) return names[0] ?? 'yourself';

    return `${names.slice(0, -1).join(', ')} and ${names[names.length - 1]}`;
});
</script>

<template>
    <div class="px-4 pt-10 pb-4 sm:px-6">
        <ConversationAvatar
            :conversation="conversation"
            size="lg"
            class="mb-4"
        />

        <h2 class="text-2xl font-bold tracking-tight text-foreground">
            <template v-if="isChannel">
                Welcome to {{ displayTitle }}
            </template>
            <template v-else>
                {{ conversationTitle }}
            </template>
        </h2>
        <p
            class="mt-1.5 max-w-xl text-sm leading-relaxed text-muted-foreground"
        >
            <template v-if="isChannel">
                This is the beginning of the
                <span class="font-medium text-foreground">
                    {{ displayTitle }}
                </span>
                channel{{
                    createdOnLabel ? `, created on ${createdOnLabel}` : ''
                }}.
                <template v-if="conversation.description">
                    {{ conversation.description }}
                </template>
            </template>
            <template v-else-if="isDirect">
                This is the beginning of your direct message history with
                <span class="font-medium text-foreground">{{
                    conversationTitle
                }}</span
                >.
            </template>
            <template v-else>
                This is the beginning of your group conversation with
                <span class="font-medium text-foreground">{{
                    groupMembersSentence
                }}</span
                >.
            </template>
        </p>
    </div>
</template>
