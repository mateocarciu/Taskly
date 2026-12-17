<script setup lang="ts">
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog.vue';
import AuthorAvatar from '@/components/discussion/AuthorAvatar.vue';
import AuthorLine from '@/components/discussion/AuthorLine.vue';
import DiscussionEntry from '@/components/discussion/DiscussionEntry.vue';
import HoverToolbar from '@/components/discussion/HoverToolbar.vue';
import ThreadConnector from '@/components/discussion/ThreadConnector.vue';
import InputError from '@/components/InputError.vue';
import TaskRichTextEditor from '@/components/tasks/TaskRichTextEditor.vue';
import { Button } from '@/components/ui/button';
import { authorName } from '@/lib/users';
import type { TaskComment } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, ref } from 'vue';

defineOptions({
    name: 'TaskCommentThreadItem',
});

const props = withDefaults(
    defineProps<{
        comment: TaskComment;
        depth?: number;
        activeReplyToId: number | null;
        replyBody: string;
        replyError?: string;
        postingReply: boolean;
    }>(),
    {
        depth: 0,
        replyError: undefined,
    },
);

const emit = defineEmits<{
    startReply: [commentId: number];
    cancelReply: [];
    updateReplyBody: [value: string];
    submitReply: [commentId: number];
    updateComment: [commentId: number, body: string];
    deleteComment: [commentId: number];
}>();

// Deepest level drawn indented, so long threads keep a usable width in the side panel.
const MAX_DEPTH = 2;

const page = usePage();
const isOwner = computed(
    () =>
        props.comment.user !== null &&
        props.comment.user.id === page.props.auth.user?.id,
);
const author = computed(() => authorName(props.comment.user));

const isEditing = ref(false);
const editBody = ref('');
const showDeleteDialog = ref(false);

const startEdit = () => {
    editBody.value = props.comment.body;
    isEditing.value = true;
};

const cancelEdit = () => {
    isEditing.value = false;
    editBody.value = '';
};

const submitEdit = () => {
    const bodyText = editBody.value.replace(/<[^>]*>/g, ' ').trim();
    if (!bodyText) return;
    emit('updateComment', props.comment.id, editBody.value);
    isEditing.value = false;
};

const isReplying = () => props.activeReplyToId === props.comment.id;
const repliesExpanded = ref(false);
const canToggleReplies = computed(() => props.depth === 0);

const flattenReplies = (comment: TaskComment): TaskComment[] =>
    (comment.replies ?? []).flatMap((reply) => [
        reply,
        ...flattenReplies(reply),
    ]);

// Expanding a top-level comment reveals its whole subtree, so the toggle counts every descendant.
const replyCount = computed(() => flattenReplies(props.comment).length);

// Replies past MAX_DEPTH join the last indented level in conversation order, so they keep a connector.
const nestedReplies = computed(() => {
    if (props.depth >= MAX_DEPTH) return [];
    if (props.depth === MAX_DEPTH - 1) return flattenReplies(props.comment);

    return props.comment.replies ?? [];
});

const visibleReplies = computed(() =>
    !canToggleReplies.value || repliesExpanded.value ? nestedReplies.value : [],
);

const isThreaded = computed(() => props.depth < MAX_DEPTH);
const hasRepliesToggle = computed(
    () => canToggleReplies.value && replyCount.value > 0,
);
const repliesToggleLabel = computed(() => {
    if (repliesExpanded.value) return 'Hide replies';

    return `Show ${replyCount.value} ${replyCount.value === 1 ? 'reply' : 'replies'}`;
});
const hasThreadBelow = computed(
    () =>
        hasRepliesToggle.value ||
        isReplying() ||
        visibleReplies.value.length > 0,
);
</script>

<template>
    <div>
        <DiscussionEntry
            class="-mx-4 py-2 sm:-mx-6"
            :class="isEditing ? 'bg-muted/50' : 'hover:bg-muted/40'"
            :editing="isEditing"
        >
            <template #gutter>
                <div class="flex shrink-0 flex-col items-center self-stretch">
                    <AuthorAvatar
                        :name="author"
                        :deleted="!comment.user"
                        class="mt-0.5"
                    />
                    <!-- Runs through the row's bottom padding to meet the first reply's connector. -->
                    <span
                        v-if="isThreaded && hasThreadBelow"
                        aria-hidden="true"
                        class="-mb-2 w-0.5 flex-1 bg-muted-foreground/35"
                    />
                </div>
            </template>

            <AuthorLine :name="author" :created-at="comment.created_at" />

            <div v-if="isEditing" class="mt-1 space-y-2">
                <TaskRichTextEditor
                    :model-value="editBody"
                    placeholder="Edit comment..."
                    @update:model-value="editBody = $event"
                />
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-8 text-xs"
                        @click="cancelEdit"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        class="h-8 text-xs"
                        @click="submitEdit"
                    >
                        Save
                    </Button>
                </div>
            </div>
            <div
                v-else
                class="comment-rich-text text-sm leading-relaxed text-foreground"
                v-html="comment.body"
            ></div>

            <template #toolbar>
                <HoverToolbar
                    v-if="!isEditing"
                    actions-label="Comment actions"
                    :can-edit="isOwner"
                    :can-delete="isOwner"
                    @reply="emit('startReply', comment.id)"
                    @edit="startEdit"
                    @delete="showDeleteDialog = true"
                />
            </template>
        </DiscussionEntry>

        <!-- ml-[17px] puts the spine under the centre of the parent's 36px avatar. -->
        <div v-if="hasThreadBelow" :class="{ 'ml-[17px]': isThreaded }">
            <div
                v-if="hasRepliesToggle"
                class="relative flex h-8 items-center pl-6"
            >
                <ThreadConnector
                    compact
                    :continues="isReplying() || visibleReplies.length > 0"
                />
                <Button
                    type="button"
                    variant="link"
                    size="sm"
                    class="h-auto gap-1 px-0 text-xs"
                    :aria-expanded="repliesExpanded"
                    @click="repliesExpanded = !repliesExpanded"
                >
                    {{ repliesToggleLabel }}
                    <ChevronDown
                        class="size-3.5 transition-transform"
                        :class="{ 'rotate-180': repliesExpanded }"
                    />
                </Button>
            </div>
            <div v-if="isReplying()" :class="{ 'relative pl-6': isThreaded }">
                <ThreadConnector
                    v-if="isThreaded"
                    :continues="visibleReplies.length > 0"
                />
                <div class="space-y-2 py-2">
                    <TaskRichTextEditor
                        :model-value="replyBody"
                        :placeholder="`Reply to ${author}...`"
                        @update:model-value="emit('updateReplyBody', $event)"
                    />
                    <InputError :message="replyError" />
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-8 text-xs"
                            @click="emit('cancelReply')"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            class="h-8 text-xs"
                            :disabled="postingReply"
                            @click="
                                () => {
                                    emit('submitReply', comment.id);
                                    repliesExpanded = true;
                                }
                            "
                        >
                            Post reply
                        </Button>
                    </div>
                </div>
            </div>

            <div
                v-for="(reply, index) in visibleReplies"
                :key="reply.id"
                :class="{ 'relative pl-6': isThreaded }"
            >
                <ThreadConnector
                    v-if="isThreaded"
                    :continues="index < visibleReplies.length - 1"
                />
                <TaskCommentThreadItem
                    :comment="reply"
                    :depth="depth + 1"
                    :active-reply-to-id="activeReplyToId"
                    :reply-body="replyBody"
                    :reply-error="replyError"
                    :posting-reply="postingReply"
                    @start-reply="emit('startReply', $event)"
                    @cancel-reply="emit('cancelReply')"
                    @update-reply-body="emit('updateReplyBody', $event)"
                    @submit-reply="emit('submitReply', $event)"
                    @update-comment="
                        (commentId, body) =>
                            emit('updateComment', commentId, body)
                    "
                    @delete-comment="
                        (commentId) => emit('deleteComment', commentId)
                    "
                />
            </div>
        </div>

        <ConfirmDeleteDialog
            v-model:open="showDeleteDialog"
            title="Delete comment"
            description="Are you sure you want to delete this comment? This action cannot be undone."
            @confirm="emit('deleteComment', comment.id)"
        />
    </div>
</template>

<style scoped>
.comment-rich-text :deep(p) {
    margin: 0;
}

.comment-rich-text :deep(p + p) {
    margin-top: 0.25rem;
}

.comment-rich-text :deep(ul),
.comment-rich-text :deep(ol) {
    margin: 0.25rem 0 0 1rem;
    padding: 0;
}

.comment-rich-text :deep(ul) {
    list-style: disc;
}

.comment-rich-text :deep(ol) {
    list-style: decimal;
}

.comment-rich-text :deep(pre) {
    margin-top: 0.25rem;
    overflow-x: auto;
}
</style>
