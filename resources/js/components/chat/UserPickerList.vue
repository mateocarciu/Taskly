<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import type { ChatUser } from '@/types/chat';
import { Check, Search, UserX } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        users: ChatUser[];
        multiple?: boolean;
        searchPlaceholder?: string;
    }>(),
    {
        multiple: false,
        searchPlaceholder: 'Search people',
    },
);

const emit = defineEmits<{
    activate: [userId: number];
}>();

const selectedIds = defineModel<number[]>({ required: true });

const { getInitials } = useInitials();
const query = ref('');

const filteredUsers = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (!q) return props.users;

    return props.users.filter(
        (user) =>
            user.name.toLowerCase().includes(q) ||
            (user.email ?? '').toLowerCase().includes(q),
    );
});

const isSelected = (userId: number): boolean =>
    selectedIds.value.includes(userId);

const toggle = (userId: number) => {
    if (!props.multiple) {
        selectedIds.value = [userId];

        return;
    }

    selectedIds.value = isSelected(userId)
        ? selectedIds.value.filter((id) => id !== userId)
        : [...selectedIds.value, userId];
};
</script>

<template>
    <div class="overflow-hidden rounded-lg border border-border bg-background">
        <div class="relative border-b border-border">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <input
                v-model="query"
                type="search"
                :placeholder="searchPlaceholder"
                :aria-label="searchPlaceholder"
                class="h-10 w-full bg-transparent pr-3 pl-9 text-sm outline-none placeholder:text-muted-foreground [&::-webkit-search-cancel-button]:hidden"
            />
        </div>

        <ul
            class="max-h-60 overflow-y-auto p-1"
            role="listbox"
            :aria-multiselectable="multiple"
            :aria-label="multiple ? 'Select people' : 'Select a person'"
        >
            <li v-for="user in filteredUsers" :key="user.id">
                <button
                    type="button"
                    role="option"
                    :aria-selected="isSelected(user.id)"
                    class="flex w-full items-center gap-3 rounded-md px-2 py-1.5 text-left transition-colors outline-none hover:bg-accent focus-visible:bg-accent focus-visible:ring-2 focus-visible:ring-ring/50"
                    :class="isSelected(user.id) && 'bg-accent/70'"
                    @click="toggle(user.id)"
                    @dblclick="emit('activate', user.id)"
                >
                    <Avatar class="size-8 border border-border">
                        <AvatarFallback
                            class="bg-primary/10 text-[11px] font-semibold text-primary"
                        >
                            {{ getInitials(user.name) }}
                        </AvatarFallback>
                    </Avatar>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium">
                            {{ user.name }}
                        </span>
                        <span
                            v-if="user.email"
                            class="block truncate text-xs text-muted-foreground"
                        >
                            {{ user.email }}
                        </span>
                    </span>
                    <span
                        class="flex size-5 shrink-0 items-center justify-center border transition-colors"
                        :class="[
                            multiple ? 'rounded-[5px]' : 'rounded-full',
                            isSelected(user.id)
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-input bg-background',
                        ]"
                        aria-hidden="true"
                    >
                        <Check
                            v-if="isSelected(user.id)"
                            class="size-3.5"
                            stroke-width="3"
                        />
                    </span>
                </button>
            </li>

            <li
                v-if="filteredUsers.length === 0"
                class="flex flex-col items-center gap-2 px-4 py-8 text-center"
            >
                <UserX class="size-6 text-muted-foreground/60" />
                <p class="text-sm text-muted-foreground">
                    {{
                        users.length === 0
                            ? 'There is nobody else to talk to yet.'
                            : 'No one matches your search.'
                    }}
                </p>
            </li>
        </ul>
    </div>
</template>
