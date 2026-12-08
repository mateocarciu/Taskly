<script setup lang="ts">
import type { MessageBodySegment } from '@/types/chat';
import LinkPreviewCard from '@/components/tasks/LinkPreviewCard.vue';
import { computed, ref } from 'vue';

const props = defineProps<{
    body: string;
}>();

const dismissedLinks = ref<Set<string>>(new Set());

const TOKEN_REGEX =
    /(https?:\/\/[^\s<>]+|`[^`\n]+`|\*\*[^*\n]+\*\*|\*[^*\n]+\*)/g;

const cleanUrl = (raw: string): { url: string; trailing: string } => {
    let url = raw;
    let trailing = '';

    while (/[.,!?;:)]$/.test(url)) {
        if (
            url.endsWith(')') &&
            (url.match(/\(/g)?.length ?? 0) >= (url.match(/\)/g)?.length ?? 0)
        ) {
            break;
        }
        trailing = url.slice(-1) + trailing;
        url = url.slice(0, -1);
    }

    return { url, trailing };
};

const lines = computed<MessageBodySegment[][]>(() => {
    if (!props.body) return [];

    return props.body.split('\n').map((line) => {
        if (!line) return [];

        const segments: MessageBodySegment[] = [];
        let lastIndex = 0;

        for (const match of line.matchAll(TOKEN_REGEX)) {
            const index = match.index ?? 0;
            const token = match[0];

            if (index > lastIndex) {
                segments.push({
                    type: 'text',
                    content: line.slice(lastIndex, index),
                });
            }

            if (token.startsWith('http://') || token.startsWith('https://')) {
                const { url, trailing } = cleanUrl(token);
                segments.push({
                    type: 'link',
                    content: url,
                    href: url,
                });
                if (trailing) {
                    segments.push({ type: 'text', content: trailing });
                }
            } else if (token.startsWith('`') && token.endsWith('`')) {
                segments.push({
                    type: 'code',
                    content: token.slice(1, -1),
                });
            } else if (token.startsWith('**') && token.endsWith('**')) {
                segments.push({
                    type: 'bold',
                    content: token.slice(2, -2),
                });
            } else if (token.startsWith('*') && token.endsWith('*')) {
                segments.push({
                    type: 'italic',
                    content: token.slice(1, -1),
                });
            }

            lastIndex = index + token.length;
        }

        if (lastIndex < line.length) {
            segments.push({
                type: 'text',
                content: line.slice(lastIndex),
            });
        }

        return segments;
    });
});

const previewUrls = computed<string[]>(() => {
    const urls: string[] = [];
    const seen = new Set<string>();

    for (const segments of lines.value) {
        for (const seg of segments) {
            if (
                seg.type === 'link' &&
                seg.href &&
                !seen.has(seg.href) &&
                !dismissedLinks.value.has(seg.href)
            ) {
                seen.add(seg.href);
                urls.push(seg.href);
            }
        }
    }

    return urls.slice(0, 3);
});

const dismissLink = (url: string) => {
    dismissedLinks.value.add(url);
};
</script>

<template>
    <div v-if="body" class="space-y-1.5">
        <div class="text-[14px] leading-[1.45] break-words text-foreground/95">
            <template v-for="(line, lineIdx) in lines" :key="lineIdx">
                <p v-if="line.length > 0" class="min-h-[1.25em]">
                    <template v-for="(seg, segIdx) in line" :key="segIdx">
                        <a
                            v-if="seg.type === 'link'"
                            :href="seg.href"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="break-all text-blue-600 underline underline-offset-2 transition-colors hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300"
                            >{{ seg.content }}</a
                        >
                        <code
                            v-else-if="seg.type === 'code'"
                            class="rounded bg-muted px-1.5 py-0.5 font-mono text-[12px] text-foreground"
                            >{{ seg.content }}</code
                        >
                        <strong
                            v-else-if="seg.type === 'bold'"
                            class="font-semibold text-foreground"
                            >{{ seg.content }}</strong
                        >
                        <em v-else-if="seg.type === 'italic'" class="italic">{{
                            seg.content
                        }}</em>
                        <template v-else>{{ seg.content }}</template>
                    </template>
                </p>
                <div v-else class="h-2" />
            </template>
        </div>

        <div v-if="previewUrls.length > 0" class="flex flex-col gap-1.5 pt-1">
            <LinkPreviewCard
                v-for="url in previewUrls"
                :key="url"
                :url="url"
                @dismiss="dismissLink(url)"
            />
        </div>
    </div>
</template>
