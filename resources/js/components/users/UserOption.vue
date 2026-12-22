<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import { Check } from '@lucide/vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        name: string;
        description?: string | null;
        avatarText?: string;
        selected?: boolean;
        indicator?: 'checkbox' | 'radio' | 'check';
    }>(),
    {
        description: null,
        avatarText: undefined,
        selected: false,
        indicator: 'check',
    },
);

const { getInitials } = useInitials();

const initials = computed(() => props.avatarText ?? getInitials(props.name));
</script>

<template>
    <button
        type="button"
        role="option"
        :aria-selected="selected"
        class="flex w-full items-center gap-3 rounded-md px-2 py-1.5 text-left transition-colors outline-none hover:bg-accent focus-visible:bg-accent focus-visible:ring-2 focus-visible:ring-ring/50"
        :class="selected && indicator !== 'check' && 'bg-accent/70'"
    >
        <Avatar class="size-8 border border-border">
            <AvatarFallback
                class="bg-primary/10 text-[11px] font-semibold text-primary"
            >
                {{ initials }}
            </AvatarFallback>
        </Avatar>
        <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-medium">{{ name }}</span>
            <span
                v-if="description"
                class="block truncate text-xs text-muted-foreground"
            >
                {{ description }}
            </span>
        </span>
        <Check
            v-if="indicator === 'check'"
            class="size-4 shrink-0 text-primary"
            :class="!selected && 'invisible'"
            aria-hidden="true"
        />
        <span
            v-else
            class="flex size-5 shrink-0 items-center justify-center border transition-colors"
            :class="[
                indicator === 'checkbox' ? 'rounded-[5px]' : 'rounded-full',
                selected
                    ? 'border-primary bg-primary text-primary-foreground'
                    : 'border-input bg-background',
            ]"
            aria-hidden="true"
        >
            <Check v-if="selected" class="size-3.5" stroke-width="3" />
        </span>
    </button>
</template>
