<script setup lang="ts">
import type { Typer } from '@/types/chat';

defineProps<{
    typers: Typer[];
}>();
</script>

<template>
    <div class="flex h-6 shrink-0 items-center px-4 sm:px-6" aria-live="polite">
        <Transition
            enter-active-class="transition-opacity duration-150"
            enter-from-class="opacity-0"
            leave-active-class="transition-opacity duration-150"
            leave-to-class="opacity-0"
        >
            <div
                v-if="typers.length > 0"
                class="flex min-w-0 items-center gap-2 text-xs text-muted-foreground"
            >
                <span class="flex items-center gap-0.5" aria-hidden="true">
                    <span
                        class="size-1.5 animate-bounce rounded-full bg-muted-foreground/70 [animation-delay:-0.3s]"
                    />
                    <span
                        class="size-1.5 animate-bounce rounded-full bg-muted-foreground/70 [animation-delay:-0.15s]"
                    />
                    <span
                        class="size-1.5 animate-bounce rounded-full bg-muted-foreground/70"
                    />
                </span>
                <span class="truncate">
                    <template v-if="typers.length === 1">
                        <span class="font-semibold text-foreground">
                            {{ typers[0].name }}
                        </span>
                        is typing…
                    </template>
                    <template v-else-if="typers.length === 2">
                        <span class="font-semibold text-foreground">
                            {{ typers[0].name }}
                        </span>
                        and
                        <span class="font-semibold text-foreground">
                            {{ typers[1].name }}
                        </span>
                        are typing…
                    </template>
                    <template v-else> Several people are typing… </template>
                </span>
            </div>
        </Transition>
    </div>
</template>
