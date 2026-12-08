<script setup lang="ts">
import ChatSidebarEmptyHint from '@/components/chat/ChatSidebarEmptyHint.vue';
import ChatSidebarSearch from '@/components/chat/ChatSidebarSearch.vue';
import ChatSidebarSection from '@/components/chat/ChatSidebarSection.vue';
import ConversationListItem from '@/components/chat/ConversationListItem.vue';
import NewConversationModal from '@/components/chat/NewConversationModal.vue';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useCollapsedSections } from '@/composables/chat/sidebar/useCollapsedSections';
import { useRestoredScroll } from '@/composables/chat/sidebar/useRestoredScroll';
import { useSidebarConversations } from '@/composables/chat/sidebar/useSidebarConversations';
import { useSidebarSearch } from '@/composables/chat/sidebar/useSidebarSearch';
import { cn } from '@/lib/utils';
import type {
    ChatConversation,
    ChatUser,
    TeamChannelGroup,
    ConversationMode,
} from '@/types/chat';
import { usePage } from '@inertiajs/vue3';
import { MessageSquarePlus, SearchX } from '@lucide/vue';
import type { ClassValue } from 'clsx';
import { computed, ref, useAttrs } from 'vue';

/**
 * The root <aside> merges the parent's `class` with its defaults through
 * tailwind-merge, so a parent can override display/width responsively
 * (e.g. `class="hidden md:flex"` or `class="flex w-full md:w-72"`).
 */
defineOptions({ inheritAttrs: false });

// attrs are not reactive, so these are read during render (which re-runs whenever the
// parent passes different attrs) rather than cached in computed refs.
const attrs = useAttrs();
const rootAttrs = () => {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    const { class: _class, ...rest } = attrs;

    return rest;
};
const rootClass = () =>
    cn(
        'flex h-full w-72 shrink-0 flex-col border-r border-sidebar-border bg-sidebar text-sidebar-foreground',
        attrs.class as ClassValue,
    );

const props = defineProps<{
    activeConversationId: number | null;
    direct: ChatConversation[];
    groups: ChatConversation[];
    channelGroups: TeamChannelGroup[];
    users: ChatUser[];
}>();

const page = usePage();
const currentUserId = computed<number | undefined>(
    () => page.props.auth.user?.id,
);

const conversations = useSidebarConversations(props, currentUserId);
const {
    direct: localDirect,
    groups: localGroups,
    markLocallyRead,
    unreadTotal,
    applyActivity,
} = conversations;

const {
    query: searchQuery,
    isSearching,
    filteredChannelGroups,
    filteredDirect,
    filteredGroups,
    hasNoResults,
} = useSidebarSearch(conversations, currentUserId);

const sections = useCollapsedSections('chat.sidebar.collapsed');

const { container: scrollContainer, onScroll } = useRestoredScroll(
    'chat.sidebar.scroll',
);

const isModalOpen = ref(false);
const modalMode = ref<ConversationMode>('direct');
const modalTeamId = ref<number | null>(null);

const openModal = (mode: ConversationMode, teamId: number | null = null) => {
    modalMode.value = mode;
    modalTeamId.value = teamId;
    isModalOpen.value = true;
};

/** Exposed so the page can apply the current user's own changes immediately. */
defineExpose({ applyActivity });
</script>

<template>
    <aside v-bind="rootAttrs()" :class="rootClass()" aria-label="Conversations">
        <div class="flex h-14 shrink-0 items-center justify-between px-4">
            <h2 class="text-[15px] font-semibold tracking-tight">Messages</h2>
            <Tooltip>
                <TooltipTrigger as-child>
                    <button
                        type="button"
                        class="inline-flex size-8 items-center justify-center rounded-md text-muted-foreground transition-colors outline-none hover:bg-sidebar-accent hover:text-sidebar-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring"
                        aria-label="New message"
                        @click="openModal('direct')"
                    >
                        <MessageSquarePlus class="size-4" />
                    </button>
                </TooltipTrigger>
                <TooltipContent side="bottom">New message</TooltipContent>
            </Tooltip>
        </div>

        <div class="shrink-0 px-3 pb-3">
            <ChatSidebarSearch v-model="searchQuery" />
        </div>

        <nav
            ref="scrollContainer"
            class="flex-1 space-y-4 overflow-y-auto px-2 pb-4"
            aria-label="Conversation list"
            @scroll.passive="onScroll"
        >
            <div
                v-if="hasNoResults"
                class="flex flex-col items-center px-4 py-10 text-center"
            >
                <SearchX class="mb-3 size-8 text-muted-foreground/60" />
                <p class="text-sm font-medium">No matches</p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Nothing found for “{{ searchQuery.trim() }}”.
                </p>
            </div>

            <template v-else>
                <ChatSidebarSection
                    v-for="group in filteredChannelGroups"
                    :key="`team-${group.team.id}`"
                    :title="group.team.name"
                    add-label="Create channel"
                    :collapsed="sections.isCollapsed(`team-${group.team.id}`)"
                    :force-open="isSearching"
                    :unread-count="unreadTotal(group.channels)"
                    @toggle="sections.toggle(`team-${group.team.id}`)"
                    @add="openModal('channel', group.team.id)"
                >
                    <ConversationListItem
                        v-for="channel in group.channels"
                        :key="channel.id"
                        :conversation="channel"
                        :active="channel.id === activeConversationId"
                        :current-user-id="currentUserId"
                        @select="markLocallyRead"
                    />
                    <ChatSidebarEmptyHint
                        v-if="group.channels.length === 0"
                        message="No channels yet."
                        action-label="Create one"
                        @action="openModal('channel', group.team.id)"
                    />
                </ChatSidebarSection>

                <ChatSidebarSection
                    v-if="!isSearching || filteredDirect.length > 0"
                    title="Direct messages"
                    add-label="New direct message"
                    :collapsed="sections.isCollapsed('direct')"
                    :force-open="isSearching"
                    :unread-count="unreadTotal(localDirect)"
                    @toggle="sections.toggle('direct')"
                    @add="openModal('direct')"
                >
                    <ConversationListItem
                        v-for="conversation in filteredDirect"
                        :key="conversation.id"
                        :conversation="conversation"
                        :active="conversation.id === activeConversationId"
                        :current-user-id="currentUserId"
                        @select="markLocallyRead"
                    />
                    <ChatSidebarEmptyHint
                        v-if="filteredDirect.length === 0"
                        message="No direct messages yet."
                        action-label="Start one"
                        @action="openModal('direct')"
                    />
                </ChatSidebarSection>

                <ChatSidebarSection
                    v-if="!isSearching || filteredGroups.length > 0"
                    title="Groups"
                    add-label="New group"
                    :collapsed="sections.isCollapsed('groups')"
                    :force-open="isSearching"
                    :unread-count="unreadTotal(localGroups)"
                    @toggle="sections.toggle('groups')"
                    @add="openModal('group')"
                >
                    <ConversationListItem
                        v-for="conversation in filteredGroups"
                        :key="conversation.id"
                        :conversation="conversation"
                        :active="conversation.id === activeConversationId"
                        :current-user-id="currentUserId"
                        @select="markLocallyRead"
                    />
                    <ChatSidebarEmptyHint
                        v-if="filteredGroups.length === 0"
                        message="No groups yet."
                        action-label="Create one"
                        @action="openModal('group')"
                    />
                </ChatSidebarSection>
            </template>
        </nav>

        <NewConversationModal
            v-model:open="isModalOpen"
            :users="users"
            :initial-mode="modalMode"
            :initial-team-id="modalTeamId"
        />
    </aside>
</template>
