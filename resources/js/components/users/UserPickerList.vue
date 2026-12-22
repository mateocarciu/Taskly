<script setup lang="ts">
import UserSearchList from '@/components/users/UserSearchList.vue';
import type { UserLabel, UserSummary } from '@/types/users';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        multiple?: boolean;
        searchPlaceholder?: string;
        emptyMessage?: string;
        teamId?: number | null;
        conversationId?: number | null;
        excludeSelf?: boolean;
    }>(),
    {
        multiple: false,
        searchPlaceholder: undefined,
        emptyMessage: undefined,
        teamId: null,
        conversationId: null,
        excludeSelf: false,
    },
);

const emit = defineEmits<{
    activate: [user: UserSummary];
}>();

/**
 * The picked people themselves, not only their ids: the list holds one page of
 * search results, so it can't tell who a previously picked id was.
 */
const selected = defineModel<UserLabel[]>({ required: true });

const selectedIds = computed(() => selected.value.map((user) => user.id));

const toggle = (user: UserSummary) => {
    if (!props.multiple) {
        selected.value = [user];

        return;
    }

    selected.value = selectedIds.value.includes(user.id)
        ? selected.value.filter((picked) => picked.id !== user.id)
        : [...selected.value, user];
};
</script>

<template>
    <UserSearchList
        class="overflow-hidden rounded-lg border border-border bg-background"
        :selected-ids="selectedIds"
        :indicator="multiple ? 'checkbox' : 'radio'"
        :list-label="multiple ? 'Select people' : 'Select a person'"
        :search-placeholder="searchPlaceholder"
        :empty-message="emptyMessage"
        :team-id="teamId"
        :conversation-id="conversationId"
        :exclude-self="excludeSelf"
        @select="toggle"
        @activate="emit('activate', $event)"
    />
</template>
