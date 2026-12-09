<script setup lang="ts">
import ScrollDownButton from '@/components/ScrollDownButton.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate } from '@/composables/useDateFormatter';
import { Link } from '@inertiajs/vue3';
import type { DashboardTaskStat } from '@/types/index';
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    tasks: DashboardTaskStat[];
}>();

const attentionScrollEl = ref<HTMLElement | null>(null);
const showAttentionScrollHint = ref(false);

const updateAttentionScrollHint = (): void => {
    const element = attentionScrollEl.value;

    if (!element) {
        showAttentionScrollHint.value = false;
        return;
    }

    const hasOverflow = element.scrollHeight > element.clientHeight + 4;
    showAttentionScrollHint.value =
        hasOverflow &&
        element.scrollTop + element.clientHeight < element.scrollHeight - 4;
};

watch(
    () => props.tasks.length,
    async () => {
        await nextTick();
        updateAttentionScrollHint();
    },
    { immediate: true },
);

const scrollToBottom = (): void => {
    const element = attentionScrollEl.value;

    element?.scrollTo({ top: element.scrollHeight, behavior: 'smooth' });
};

onMounted(() => {
    updateAttentionScrollHint();
});

onBeforeUnmount(() => {
    showAttentionScrollHint.value = false;
});
</script>

<template>
    <Card class="w-full min-w-0">
        <CardHeader class="pb-2">
            <CardTitle class="text-base">To Handle Now</CardTitle>
            <p class="text-xs text-muted-foreground">
                Tasks that need your immediate attention.
            </p>
        </CardHeader>
        <CardContent class="p-0">
            <div
                ref="attentionScrollEl"
                class="relative max-h-64 space-y-2 overflow-y-auto sm:max-h-80 md:max-h-96"
                @scroll="updateAttentionScrollHint"
            >
                <div class="space-y-2 px-3 sm:px-4">
                    <Link
                        v-for="task in tasks"
                        :key="task.id"
                        :href="`/tasks?id=${task.id}`"
                        class="block flex items-center justify-between gap-3 rounded-lg border p-3 transition-colors hover:bg-accent/40"
                    >
                        <div class="min-w-0 space-y-1">
                            <p class="truncate text-sm font-medium">
                                {{ task.title }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ task.column_name }}
                                <span v-if="task.due_date">
                                    · due {{ formatDate(task.due_date) }}
                                </span>
                            </p>
                        </div>
                        <span
                            class="shrink-0 rounded-full bg-destructive/10 px-2 py-1 text-xs font-medium text-destructive"
                        >
                            {{ task.reason }}
                        </span>
                    </Link>
                </div>

                <p
                    v-if="!tasks.length"
                    class="px-3 py-3 text-sm text-muted-foreground sm:px-4"
                >
                    No urgent task right now.
                </p>

                <ScrollDownButton
                    :visible="showAttentionScrollHint"
                    class="sticky bottom-0 bg-linear-to-b from-transparent to-background/80 px-3 py-3 sm:px-4"
                    @click="scrollToBottom"
                >
                    More below
                </ScrollDownButton>
            </div>
        </CardContent>
    </Card>
</template>
