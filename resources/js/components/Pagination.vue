<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { pageWindow } from '@/lib/pagination';
import { router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, MoreHorizontal } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    currentPage: number;
    lastPage: number;
}>();

const pages = computed(() => pageWindow(props.currentPage, props.lastPage));

const goTo = (page: number) => {
    if (page < 1 || page > props.lastPage || page === props.currentPage) return;

    const url = new URL(window.location.href);
    url.searchParams.set('page', String(page));

    router.get(url.pathname + url.search, {}, { preserveScroll: true });
};
</script>

<template>
    <nav aria-label="Pagination" class="flex items-center gap-1">
        <Tooltip>
            <TooltipTrigger as-child>
                <Button
                    variant="ghost"
                    size="icon-sm"
                    aria-label="Previous page"
                    :disabled="currentPage <= 1"
                    @click="goTo(currentPage - 1)"
                >
                    <ChevronLeft class="size-4" />
                </Button>
            </TooltipTrigger>
            <TooltipContent>Previous page</TooltipContent>
        </Tooltip>

        <template v-for="item in pages" :key="item">
            <span
                v-if="typeof item !== 'number'"
                class="flex size-8 items-center justify-center text-muted-foreground"
                aria-hidden="true"
            >
                <MoreHorizontal class="size-4" />
            </span>
            <Button
                v-else
                :variant="item === currentPage ? 'outline' : 'ghost'"
                size="icon-sm"
                class="tabular-nums"
                :aria-label="`Page ${item}`"
                :aria-current="item === currentPage ? 'page' : undefined"
                @click="goTo(item)"
            >
                {{ item }}
            </Button>
        </template>

        <Tooltip>
            <TooltipTrigger as-child>
                <Button
                    variant="ghost"
                    size="icon-sm"
                    aria-label="Next page"
                    :disabled="currentPage >= lastPage"
                    @click="goTo(currentPage + 1)"
                >
                    <ChevronRight class="size-4" />
                </Button>
            </TooltipTrigger>
            <TooltipContent>Next page</TooltipContent>
        </Tooltip>
    </nav>
</template>
