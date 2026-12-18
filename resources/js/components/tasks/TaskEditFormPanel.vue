<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TagSelector from '@/components/tags/TagSelector.vue';
import TaskEditFormSkeleton from '@/components/tasks/TaskEditFormSkeleton.vue';
import TaskRichTextEditor from '@/components/tasks/TaskRichTextEditor.vue';
import { Button } from '@/components/ui/button';
import { DialogFooter } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import UserCombobox from '@/components/users/UserCombobox.vue';
import DateTimeField from '@/components/calendar/DateTimeField.vue';
import type { Tag, TaskAttachment, TaskEditFormState } from '@/types';
import type { UserLabel } from '@/types/users';
import { Save } from '@lucide/vue';
import { ref } from 'vue';

const props = defineProps<{
    form: TaskEditFormState;
    teamId: number | null;
    assignee?: UserLabel | null;
    reporter?: UserLabel | null;
    isLoadingDetails: boolean;
    initialTags?: Tag[];
    availableTags?: Tag[];
    existingAttachments?: TaskAttachment[];
}>();

const emit = defineEmits<{
    submit: [];
    cancel: [];
    'update:title': [value: string];
    'update:description': [value: string];
    'update:due-date': [value: string];
    'update:assigned-to': [value: number | null];
    'update:created-by': [value: number | null];
    'update:tag-ids': [value: number[]];
    'update:attachments': [value: File[]];
    'update:removed-attachment-ids': [value: string[]];
}>();

const selectedTags = ref<Tag[]>(props.initialTags ?? []);

const onTagsUpdated = (tags: Tag[]) => {
    selectedTags.value = tags;
    emit(
        'update:tag-ids',
        tags.map((t) => t.id),
    );
};
</script>

<template>
    <TaskEditFormSkeleton v-if="isLoadingDetails" />

    <form
        v-else
        class="space-y-6 p-6 lg:flex lg:h-full lg:min-h-0 lg:flex-col lg:space-y-0 lg:p-0"
        @submit.prevent="$emit('submit')"
    >
        <!-- Scrollable Content on desktop, normal flow on mobile -->
        <div
            class="lg:flex-1 lg:overflow-y-auto lg:overscroll-contain lg:p-6 lg:pr-8"
        >
            <div class="space-y-4">
                <div class="grid gap-2">
                    <Label for="edit-task-title">Title</Label>
                    <Input
                        id="edit-task-title"
                        type="text"
                        placeholder="Enter task title..."
                        :model-value="form.title"
                        @update:model-value="
                            $emit('update:title', String($event))
                        "
                    />
                    <InputError :message="form.errors.title" />
                </div>

                <div class="grid gap-2">
                    <Label for="edit-task-description">Description</Label>
                    <TaskRichTextEditor
                        :model-value="form.description"
                        placeholder="Add more details..."
                        min-height="20rem"
                        :show-attachments="true"
                        :existing-attachments="existingAttachments"
                        :pending-files="form.attachments"
                        :removed-ids="form.removed_attachment_ids"
                        @update:model-value="
                            $emit('update:description', $event)
                        "
                        @update:attachments="
                            $emit('update:attachments', $event)
                        "
                        @update:removed-attachment-ids="
                            $emit('update:removed-attachment-ids', $event)
                        "
                    />
                    <InputError :message="form.errors.description" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label>Due date</Label>
                        <DateTimeField
                            :model-value="form.due_date"
                            :error="form.errors.due_date"
                            @update:model-value="
                                $emit('update:due-date', $event)
                            "
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label>Assigned to</Label>
                        <UserCombobox
                            :model-value="form.assigned_to"
                            :selected="assignee"
                            none-label="Unassigned"
                            heading="Assign task"
                            :team-id="teamId"
                            @update:model-value="
                                $emit('update:assigned-to', $event)
                            "
                        />
                        <InputError :message="form.errors.assigned_to" />
                    </div>
                </div>

                <div class="grid items-start gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label>Reporter</Label>
                        <UserCombobox
                            :model-value="form.created_by"
                            :selected="reporter"
                            heading="Set reporter"
                            :team-id="teamId"
                            @update:model-value="
                                $emit('update:created-by', $event)
                            "
                        />
                        <InputError :message="form.errors.created_by" />
                    </div>

                    <TagSelector
                        :selected="selectedTags"
                        :available-tags="availableTags"
                        @update:selected="onTagsUpdated"
                    />
                </div>
            </div>
        </div>

        <!-- Sticky Footer on desktop, normal flow on mobile -->
        <div
            class="pt-4 lg:shrink-0 lg:border-t lg:border-border lg:bg-background lg:px-6 lg:py-4"
        >
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    @click="$emit('cancel')"
                >
                    Cancel
                </Button>
                <Button
                    type="submit"
                    :disabled="
                        (!form.isDirty &&
                            form.attachments.length === 0 &&
                            form.removed_attachment_ids.length === 0) ||
                        form.processing ||
                        isLoadingDetails
                    "
                >
                    <Spinner v-if="form.processing" />
                    <Save v-else class="size-4" />
                    Save changes
                </Button>
            </DialogFooter>
        </div>
    </form>
</template>
