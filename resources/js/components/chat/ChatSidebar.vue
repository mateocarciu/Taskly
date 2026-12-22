<script setup lang="ts">
import ChatSidebarChannels from '@/components/chat/ChatSidebarChannels.vue';
import ChatSidebarDirectMessages from '@/components/chat/ChatSidebarDirectMessages.vue';
import ChatSidebarHeader from '@/components/chat/ChatSidebarHeader.vue';
import ChatSidebarSearch from '@/components/chat/ChatSidebarSearch.vue';
import ChatSidebarSkeleton from '@/components/chat/ChatSidebarSkeleton.vue';
import NewConversationModal from '@/components/chat/NewConversationModal.vue';
import {
    ResizableHandle,
    ResizablePanel,
    ResizablePanelGroup,
} from '@/components/ui/resizable';
import { useCollapsedSections } from '@/composables/chat/sidebar/useCollapsedSections';
import { useSidebarConversations } from '@/composables/chat/sidebar/useSidebarConversations';
import { useChatPermissions } from '@/composables/chat/useChatPermissions';
import { useSidebarSearch } from '@/composables/chat/sidebar/useSidebarSearch';
import {
    useSidebarStore,
    useSidebarSync,
} from '@/composables/chat/sidebar/useSidebarStore';
import { cn } from '@/lib/utils';
import type { ConversationMode } from '@/types/chat';
import { usePage } from '@inertiajs/vue3';
import { SearchX } from '@lucide/vue';
import type { ClassValue } from 'clsx';
import { computed, ref, useAttrs } from 'vue';

/**
 * The root <aside> merges the parent's `class` with its defaults through
 * tailwind-merge, so a parent can override display/width responsively
 * (e.g. `class="hidden md:flex"` or `class="flex w-full md:w-72"`).
 */
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    activeConversationId: number | null;
}>();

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

const page = usePage();
const currentUserId = computed<number | undefined>(
    () => page.props.auth.user?.id,
);

useSidebarSync(currentUserId);
const store = useSidebarStore();
const { isLoaded } = store;

const conversations = useSidebarConversations(
    () => props.activeConversationId,
    currentUserId,
);
const { markLocallyRead, unreadTotal, directUnreadTotal, applyActivity } =
    conversations;

const {
    query: searchQuery,
    isSearching,
    filteredChannelGroups,
    filteredDirectMessages,
    hasNoResults,
    hasMoreResults,
    isLoadingMoreResults,
    loadMoreResults,
} = useSidebarSearch(conversations, currentUserId);

const sections = useCollapsedSections('chat.sidebar.collapsed');
const { canCreateChannels } = useChatPermissions();

const showsDirectMessages = computed(
    () => !isSearching.value || filteredDirectMessages.value.length > 0,
);
const showsChannels = computed(() => filteredChannelGroups.value.length > 0);
const isDirectCollapsed = computed(
    () => sections.isCollapsed('direct') && !isSearching.value,
);

const isSplit = computed(
    () =>
        showsDirectMessages.value &&
        showsChannels.value &&
        !isDirectCollapsed.value,
);

const hasMoreDirectMessages = computed(() =>
    isSearching.value ? hasMoreResults.value : store.hasMoreDirect.value,
);
const isLoadingMoreDirectMessages = computed(() =>
    isSearching.value ? isLoadingMoreResults.value : store.isLoadingMore.value,
);
const loadMoreDirectMessages = () =>
    isSearching.value ? loadMoreResults() : store.loadMoreDirect();

const directList = computed(() => ({
    conversations: filteredDirectMessages.value,
    activeConversationId: props.activeConversationId,
    currentUserId: currentUserId.value,
    unreadCount: directUnreadTotal.value,
    collapsed: sections.isCollapsed('direct'),
    forceOpen: isSearching.value,
    hasMore: hasMoreDirectMessages.value,
    isLoadingMore: isLoadingMoreDirectMessages.value,
    loadMore: loadMoreDirectMessages,
}));

const directListEvents = {
    toggle: () => sections.toggle('direct'),
    add: () => openModal('direct'),
    select: markLocallyRead,
};

const channelList = computed(() => ({
    groups: filteredChannelGroups.value,
    activeConversationId: props.activeConversationId,
    currentUserId: currentUserId.value,
    isCollapsed: sections.isCollapsed,
    unreadTotal,
    forceOpen: isSearching.value,
    canCreate: canCreateChannels.value,
}));

const channelListEvents = {
    toggle: sections.toggle,
    add: (teamId: number) => openModal('channel', teamId),
    select: markLocallyRead,
};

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
        <ChatSidebarHeader @new-message="openModal('direct')" />

        <div class="shrink-0 px-3 pb-3">
            <ChatSidebarSearch v-model="searchQuery" />
        </div>

        <nav
            class="flex min-h-0 flex-1 flex-col px-2 pb-4"
            aria-label="Conversation list"
        >
            <ChatSidebarSkeleton v-if="!isLoaded" />

            <div
                v-else-if="hasNoResults"
                class="flex flex-col items-center px-4 py-10 text-center"
            >
                <SearchX class="mb-3 size-8 text-muted-foreground/60" />
                <p class="text-sm font-medium">No matches</p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Nothing found for “{{ searchQuery.trim() }}”.
                </p>
            </div>

            <ResizablePanelGroup
                v-else-if="isSplit"
                direction="vertical"
                auto-save-id="chat.sidebar.split"
                class="min-h-0 flex-1"
            >
                <ResizablePanel :default-size="50" :min-size="20">
                    <ChatSidebarDirectMessages
                        class="h-full pb-2"
                        v-bind="directList"
                        v-on="directListEvents"
                    />
                </ResizablePanel>
                <ResizableHandle
                    class="bg-sidebar-border transition-colors hover:bg-sidebar-ring data-[orientation=vertical]:after:h-3 data-[state=drag]:bg-sidebar-ring"
                    aria-label="Resize direct messages and channels"
                />
                <ResizablePanel :default-size="50" :min-size="20">
                    <ChatSidebarChannels
                        class="h-full pt-3"
                        v-bind="channelList"
                        v-on="channelListEvents"
                    />
                </ResizablePanel>
            </ResizablePanelGroup>

            <template v-else>
                <ChatSidebarDirectMessages
                    v-if="showsDirectMessages"
                    :class="showsChannels ? 'shrink-0' : 'flex-1'"
                    v-bind="directList"
                    v-on="directListEvents"
                />
                <ChatSidebarChannels
                    v-if="showsChannels"
                    :class="
                        cn(
                            'flex-1',
                            showsDirectMessages &&
                                'mt-3 border-t border-sidebar-border pt-3',
                        )
                    "
                    v-bind="channelList"
                    v-on="channelListEvents"
                />
            </template>
        </nav>

        <NewConversationModal
            v-model:open="isModalOpen"
            :initial-mode="modalMode"
            :initial-team-id="modalTeamId"
        />
    </aside>
</template>
