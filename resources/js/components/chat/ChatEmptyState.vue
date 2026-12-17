<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { useChatPermissions } from '@/composables/chat/useChatPermissions';
import { Hash, MessageSquarePlus, MessagesSquare, Users } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    /** Conversations the user already has: switches between "resume" and "start" copy. */
    conversationCount: number;
}>();

defineEmits<{
    start: [mode: 'direct' | 'channel'];
}>();

const { canCreateChannels } = useChatPermissions();

const hasConversations = computed(() => props.conversationCount > 0);
</script>

<template>
    <section
        class="relative hidden min-w-0 flex-1 items-center justify-center overflow-y-auto bg-background p-8 md:flex"
        aria-labelledby="chat-empty-title"
    >
        <div
            class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_center,color-mix(in_oklab,var(--color-primary)_5%,transparent),transparent_65%)]"
            aria-hidden="true"
        />

        <div class="relative flex max-w-md flex-col items-center text-center">
            <div class="relative mb-6" aria-hidden="true">
                <div
                    class="flex size-20 items-center justify-center rounded-3xl bg-primary/10 text-primary shadow-xs ring-1 ring-primary/15"
                >
                    <MessagesSquare class="size-9" />
                </div>
                <div
                    class="absolute -top-2 -right-3 flex size-8 items-center justify-center rounded-xl border border-border bg-background text-muted-foreground shadow-sm"
                >
                    <Hash class="size-4" />
                </div>
                <div
                    class="absolute -bottom-2 -left-3 flex size-8 items-center justify-center rounded-xl border border-border bg-background text-muted-foreground shadow-sm"
                >
                    <Users class="size-4" />
                </div>
            </div>

            <h1
                id="chat-empty-title"
                class="text-xl font-semibold tracking-tight text-foreground"
            >
                <template v-if="hasConversations">
                    Pick up where you left off
                </template>
                <template v-else>Start your first conversation</template>
            </h1>
            <p class="mt-2 text-sm leading-relaxed text-muted-foreground">
                <template v-if="hasConversations">
                    Select a channel or a direct message from the sidebar, or
                    start something new with your teammates.
                </template>
                <template v-else-if="canCreateChannels">
                    Send a direct message to a colleague or create a channel to
                    keep your team's discussions in one place.
                </template>
                <template v-else>
                    Send a direct message to a colleague or start a group to
                    keep your discussions in one place.
                </template>
            </p>

            <div
                class="mt-6 flex flex-col items-stretch gap-2 sm:flex-row sm:items-center"
            >
                <Button @click="$emit('start', 'direct')">
                    <MessageSquarePlus class="size-4" />
                    New message
                </Button>
                <Button
                    v-if="canCreateChannels"
                    variant="outline"
                    @click="$emit('start', 'channel')"
                >
                    <Hash class="size-4" />
                    Create channel
                </Button>
            </div>
        </div>
    </section>
</template>
