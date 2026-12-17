<script setup lang="ts">
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import { UserX } from '@lucide/vue';

defineProps<{
    name: string;
    deleted?: boolean;
}>();

const { getInitials } = useInitials();
</script>

<template>
    <Avatar class="size-9 border border-border/80 shadow-2xs">
        <AvatarFallback v-if="deleted" class="bg-muted text-muted-foreground">
            <UserX class="size-4" />
        </AvatarFallback>
        <AvatarFallback
            v-else
            class="bg-primary/10 text-xs font-semibold text-primary"
        >
            {{ getInitials(name) }}
        </AvatarFallback>
    </Avatar>
</template>
