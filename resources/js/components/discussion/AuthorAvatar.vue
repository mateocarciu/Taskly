<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';

defineProps<{
    name: string;
}>();

const { getInitials } = useInitials();
</script>

<template>
    <Avatar class="size-9 border border-border/80 shadow-2xs">
        <AvatarFallback
            class="bg-primary/10 text-xs font-semibold text-primary"
        >
            {{ getInitials(name) }}
        </AvatarFallback>
    </Avatar>
</template>
