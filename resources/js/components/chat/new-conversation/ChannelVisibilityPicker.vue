<script setup lang="ts">
import { Hash, Info, Lock } from '@lucide/vue';

defineProps<{
    teamName: string;
}>();

const isPrivate = defineModel<boolean>('isPrivate', { required: true });

const options = [
    {
        value: false,
        label: 'Public',
        description: 'Open to the whole team',
        icon: Hash,
    },
    {
        value: true,
        label: 'Private',
        description: 'Invite-only members',
        icon: Lock,
    },
];
</script>

<template>
    <div
        role="radiogroup"
        aria-labelledby="channel-visibility"
        class="grid grid-cols-2 gap-2"
    >
        <button
            v-for="option in options"
            :key="option.label"
            type="button"
            role="radio"
            :aria-checked="isPrivate === option.value"
            class="flex items-start gap-3 rounded-lg border p-3 text-left transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
            :class="
                isPrivate === option.value
                    ? 'border-primary bg-primary/5'
                    : 'border-border hover:bg-accent/50'
            "
            @click="isPrivate = option.value"
        >
            <component
                :is="option.icon"
                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
            />
            <span>
                <span class="block text-sm font-medium">
                    {{ option.label }}
                </span>
                <span class="block text-xs text-muted-foreground">
                    {{ option.description }}
                </span>
            </span>
        </button>
    </div>

    <p
        class="flex items-start gap-2 rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground"
    >
        <Info class="mt-px size-3.5 shrink-0" />
        <span v-if="isPrivate">
            Owners and admins can always see private channels.
        </span>
        <span v-else>
            All members of
            <span class="font-medium text-foreground">{{
                teamName || 'the team'
            }}</span>
            are added automatically.
        </span>
    </p>
</template>
