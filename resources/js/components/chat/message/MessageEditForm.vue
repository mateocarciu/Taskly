<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { nextTick, ref } from 'vue';

defineProps<{
    error?: string;
    processing: boolean;
}>();

const emit = defineEmits<{
    save: [];
    cancel: [];
}>();

const body = defineModel<string>({ required: true });

const textareaRef = ref<{ $el?: HTMLTextAreaElement } | null>(null);

const focus = () => {
    nextTick(() => {
        const el = textareaRef.value?.$el as HTMLTextAreaElement | undefined;
        el?.focus();
    });
};

const handleKeydown = (event: KeyboardEvent) => {
    // Ignore keys that confirm an IME composition (e.g. Japanese, Chinese).
    if (event.isComposing || event.keyCode === 229) return;

    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        emit('cancel');

        return;
    }

    if (
        event.key === 'Enter' &&
        !event.shiftKey &&
        !event.altKey &&
        !event.ctrlKey &&
        !event.metaKey
    ) {
        event.preventDefault();
        emit('save');
    }
};

defineExpose({ focus });
</script>

<template>
    <div class="mt-1 space-y-2">
        <Textarea
            ref="textareaRef"
            v-model="body"
            rows="2"
            class="min-h-16 resize-none bg-background text-sm"
            aria-label="Edit message"
            @keydown="handleKeydown"
        />
        <InputError :message="error" />
        <div class="flex items-center gap-2 text-xs">
            <Button
                size="sm"
                class="h-7 px-3 text-xs"
                :disabled="processing || !body.trim()"
                @click="emit('save')"
            >
                {{ processing ? 'Saving...' : 'Save' }}
            </Button>
            <Button
                size="sm"
                variant="outline"
                class="h-7 px-3 text-xs"
                @click="emit('cancel')"
            >
                Cancel
            </Button>
            <span class="text-[11px] text-muted-foreground">
                Esc to cancel · Enter to save
            </span>
        </div>
    </div>
</template>
