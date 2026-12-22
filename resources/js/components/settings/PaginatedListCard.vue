<script setup lang="ts" generic="T extends { id: number }">
import Pagination from '@/components/Pagination.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { Paginated } from '@/types';
import { computed } from 'vue';

const props = defineProps<{
    title: string;
    description: string;
    page: Paginated<T>;
    emptyMessage: string;
    noun: [string, string];
}>();

defineSlots<{
    toolbar?: () => unknown;
    item: (props: { item: T }) => unknown;
    footer?: () => unknown;
}>();

const summary = computed(() => {
    const { total, from, to, last_page } = props.page;
    const noun = props.noun[total === 1 ? 0 : 1];

    if (last_page === 1) return `${total} ${noun}`;

    const range = from === to ? `${from}` : `${from}–${to}`;

    return `${range} of ${total} ${noun}`;
});
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle class="text-base">{{ title }}</CardTitle>
            <CardDescription>{{ description }}</CardDescription>
        </CardHeader>

        <CardContent class="space-y-4">
            <slot name="toolbar" />

            <ul class="divide-y divide-border rounded-lg border">
                <template v-for="item in page.data" :key="item.id">
                    <slot name="item" :item="item" />
                </template>

                <li
                    v-if="page.data.length === 0"
                    class="px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    {{ emptyMessage }}
                </li>
            </ul>

            <div
                v-if="page.total > 0"
                class="flex flex-wrap items-center justify-between gap-3"
            >
                <p class="text-xs text-muted-foreground tabular-nums">
                    {{ summary }}
                </p>
                <Pagination
                    v-if="page.last_page > 1"
                    :current-page="page.current_page"
                    :last-page="page.last_page"
                />
            </div>

            <slot name="footer" />
        </CardContent>
    </Card>
</template>
