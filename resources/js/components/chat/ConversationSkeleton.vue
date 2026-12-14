<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';

const day = [
    { author: 'w-24', lines: ['w-3/5'] },
    { author: null, lines: ['w-2/5'] },
    { author: 'w-20', lines: ['w-4/5', 'w-1/2'] },
    { author: 'w-28', lines: ['w-1/3'] },
    { author: null, lines: ['w-1/2'] },
    { author: 'w-24', lines: ['w-2/3'] },
];

const days = 4;
</script>

<template>
    <div
        class="flex min-w-0 flex-1 flex-col bg-background"
        aria-busy="true"
        aria-label="Loading conversation"
    >
        <div
            class="flex h-14 shrink-0 items-center gap-3 border-b border-border px-4 sm:px-6"
        >
            <Skeleton class="size-8 shrink-0 rounded-full" />
            <div class="space-y-1.5">
                <Skeleton class="h-3.5 w-36" />
                <Skeleton class="h-2.5 w-20" />
            </div>
        </div>

        <div
            class="flex min-h-0 flex-1 flex-col justify-end overflow-hidden pb-3"
        >
            <template v-for="dayIndex in days" :key="dayIndex">
                <div class="my-3 flex items-center gap-3 px-4 sm:px-6">
                    <div class="h-px flex-1 bg-border" />
                    <Skeleton class="h-2.5 w-16" />
                    <div class="h-px flex-1 bg-border" />
                </div>

                <div
                    v-for="(entry, index) in day"
                    :key="index"
                    :class="[
                        'flex items-start gap-3 px-4 sm:px-6',
                        entry.author ? 'pt-2.5 pb-1' : 'py-0.5',
                    ]"
                >
                    <Skeleton
                        v-if="entry.author"
                        class="mt-0.5 size-9 shrink-0 rounded-full"
                    />
                    <div v-else class="w-9 shrink-0" />

                    <div class="min-w-0 flex-1">
                        <div
                            v-if="entry.author"
                            class="flex h-5 items-center gap-2"
                        >
                            <Skeleton :class="['h-3.5', entry.author]" />
                            <Skeleton class="h-2.5 w-8" />
                        </div>
                        <div
                            v-for="line in entry.lines"
                            :key="line"
                            class="flex h-6 items-center"
                        >
                            <Skeleton :class="['h-3', line]" />
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <div class="shrink-0 px-4 pb-4 sm:px-6">
            <div
                class="rounded-xl border border-border bg-background shadow-xs"
            >
                <div class="flex min-h-11 items-center px-3.5 pt-3 pb-1">
                    <Skeleton class="h-3 w-40" />
                </div>
                <div class="flex items-center gap-1 px-2 pb-2">
                    <Skeleton class="size-8 rounded-lg" />
                    <Skeleton class="size-8 rounded-lg" />
                    <Skeleton class="ml-auto size-8 rounded-lg" />
                </div>
            </div>
        </div>
    </div>
</template>
