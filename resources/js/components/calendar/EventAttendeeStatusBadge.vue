<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import type { CalendarEvent } from '@/types';
import { Check, Clock, X } from '@lucide/vue';

withDefaults(
    defineProps<{
        status:
            | NonNullable<CalendarEvent['user_participation_status']>
            | 'new'
            | null;
        compact?: boolean;
    }>(),
    { compact: false },
);
</script>

<template>
    <Badge
        v-if="status === 'accepted'"
        variant="outline"
        class="border-emerald-500/30 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400"
        :class="compact ? 'shrink-0 text-[10px]' : 'text-[11px]'"
    >
        <Check :class="compact ? 'mr-0.5 size-2.5' : 'mr-1 size-3'" />
        Accepted
    </Badge>
    <Badge
        v-else-if="status === 'declined'"
        variant="outline"
        class="border-destructive/30 bg-destructive/10 text-destructive"
        :class="compact ? 'shrink-0 text-[10px]' : 'text-[11px]'"
    >
        <X :class="compact ? 'mr-0.5 size-2.5' : 'mr-1 size-3'" />
        Declined
    </Badge>
    <Badge
        v-else-if="status === 'new'"
        variant="secondary"
        :class="compact ? 'shrink-0 text-[10px]' : 'text-[11px]'"
    >
        New
    </Badge>
    <Badge
        v-else
        variant="outline"
        class="border-amber-500/30 bg-amber-500/10 text-amber-600 dark:text-amber-400"
        :class="compact ? 'shrink-0 text-[10px]' : 'text-[11px]'"
    >
        <Clock :class="compact ? 'mr-0.5 size-2.5' : 'mr-1 size-3'" />
        Pending
    </Badge>
</template>
