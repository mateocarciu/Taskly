<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
</script>

<template>
    <div class="space-y-4" aria-busy="true" aria-label="Loading conversations">
        <div v-for="section in 2" :key="section" class="space-y-1">
            <Skeleton class="mx-2 my-2 h-3 w-24" />
            <div
                v-for="row in 4"
                :key="row"
                class="flex items-center gap-3 px-2 py-1.5"
            >
                <Skeleton class="size-8 shrink-0 rounded-full" />
                <div class="flex-1 space-y-1.5">
                    <Skeleton class="h-3 w-2/3" />
                    <Skeleton class="h-2.5 w-1/2" />
                </div>
            </div>
        </div>
    </div>
</template>
