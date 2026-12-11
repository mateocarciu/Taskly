<script setup lang="ts">
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { Search, X } from '@lucide/vue';
import { ref } from 'vue';

const query = defineModel<string>({ required: true });

const input = ref<HTMLInputElement | null>(null);

const clear = () => {
    query.value = '';
    input.value?.focus();
};
</script>

<template>
    <div class="relative">
        <Search
            class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
        <input
            ref="input"
            v-model="query"
            type="search"
            placeholder="Search conversations"
            aria-label="Search conversations"
            class="h-8 w-full rounded-md border border-sidebar-border bg-background pr-8 pl-8 text-[13px] shadow-2xs transition-colors outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40 [&::-webkit-search-cancel-button]:hidden"
            @keydown.esc="query = ''"
        />
        <Tooltip v-if="query">
            <TooltipTrigger as-child>
                <button
                    type="button"
                    class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 items-center justify-center rounded-sm text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    aria-label="Clear search"
                    @click="clear"
                >
                    <X class="size-3.5" />
                </button>
            </TooltipTrigger>
            <TooltipContent side="bottom">Clear search</TooltipContent>
        </Tooltip>
    </div>
</template>
