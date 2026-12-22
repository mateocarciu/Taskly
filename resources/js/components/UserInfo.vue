<script setup lang="ts">
import PresenceDot from '@/components/chat/presence/PresenceDot.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { usePresenceStore } from '@/composables/chat/presence/usePresenceStore';
import { useInitials } from '@/composables/useInitials';
import type { User } from '@/types';
import { computed } from 'vue';

interface Props {
    user: User;
    showEmail?: boolean;
    showPresence?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    showEmail: false,
    showPresence: false,
});

const { getInitials } = useInitials();
const { isSelfOnline } = usePresenceStore();

// Compute whether we should show the avatar image
const showAvatar = computed(
    () => props.user.avatar && props.user.avatar !== '',
);
</script>

<template>
    <span class="relative flex shrink-0">
        <Avatar class="h-8 w-8 overflow-hidden rounded-lg">
            <AvatarImage
                v-if="showAvatar"
                :src="user.avatar!"
                :alt="user.name"
            />
            <AvatarFallback class="rounded-lg text-black dark:text-white">
                {{ getInitials(user.name) }}
            </AvatarFallback>
        </Avatar>
        <PresenceDot
            v-if="showPresence"
            class="ring-sidebar group-hover/menu-item:ring-sidebar-accent group-has-data-[state=open]/menu-item:ring-sidebar-accent"
            :online="isSelfOnline"
        />
    </span>

    <div class="grid flex-1 text-left text-sm leading-tight">
        <span class="truncate font-medium">{{ user.name }}</span>
        <span v-if="showEmail" class="truncate text-xs text-muted-foreground">{{
            user.email
        }}</span>
    </div>
</template>
