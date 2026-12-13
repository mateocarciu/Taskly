<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import DateTimeField from '@/components/calendar/DateTimeField.vue';
import TagSelector from '@/components/tags/TagSelector.vue';
import TaskRichTextEditor from '@/components/tasks/TaskRichTextEditor.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import UserCombobox from '@/components/users/UserCombobox.vue';
import { store } from '@/routes/tasks';
import type { AppPageProps, Tag, TaskForm } from '@/types';
import type { UserLabel } from '@/types/users';
import { useForm, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

defineProps<{
    teamId: number | null;
    availableTags?: Tag[];
}>();

const page = usePage<AppPageProps>();
const isOpen = ref(false);
const currentUserId = computed(() => page.props.auth.user.id ?? null);
// Both people default to the current user, who may not be on the first page of results.
const currentUser = computed<UserLabel>(() => ({
    id: page.props.auth.user.id,
    name: page.props.auth.user.name,
}));

const form = useForm<TaskForm>({
    title: '',
    description: '',
    due_date: '',
    assigned_to: currentUserId.value,
    created_by: currentUserId.value,
    tag_ids: [],
    attachments: [],
});

const selectedTags = ref<Tag[]>([]);

const onTagsUpdated = (tags: Tag[]) => {
    selectedTags.value = tags;
    form.tag_ids = tags.map((t) => t.id);
};

const submit = () => {
    if (form.isDirty || form.attachments.length > 0) {
        form.submit(store(), {
            onSuccess: () => {
                form.reset();
                form.assigned_to = currentUserId.value;
                form.created_by = currentUserId.value;
                form.tag_ids = [];
                selectedTags.value = [];
                isOpen.value = false;
                toast.success('Task created');
            },
            onError: (errors) => {
                if (errors.column_id) {
                    toast.error(errors.column_id);
                    isOpen.value = false;
                }
            },
        });
    }
};
</script>

<template>
    <Dialog v-model:open="isOpen">
        <DialogTrigger as-child>
            <Button>
                <Plus class="size-4" />
                New Task
            </Button>
        </DialogTrigger>
        <DialogContent
            class="w-[96vw] max-w-[980px] overflow-hidden p-0 sm:max-w-[980px]"
            @open-auto-focus.prevent
        >
            <div
                class="flex max-h-[92vh] flex-col gap-4 overflow-y-auto overscroll-contain p-6"
            >
                <DialogHeader>
                    <DialogTitle>Create a new task</DialogTitle>
                    <DialogDescription>
                        Add a task to your team's list
                    </DialogDescription>
                </DialogHeader>

                <form @submit.prevent="submit" class="space-y-4">
                    <div class="grid gap-2">
                        <Label for="task-title">Title</Label>
                        <Input
                            id="task-title"
                            type="text"
                            placeholder="Enter task title..."
                            v-model="form.title"
                        />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="task-description">Description</Label>
                        <TaskRichTextEditor
                            :model-value="form.description"
                            placeholder="Add more details..."
                            min-height="20rem"
                            :show-attachments="true"
                            :pending-files="form.attachments"
                            @update:model-value="form.description = $event"
                            @update:attachments="form.attachments = $event"
                        />
                        <InputError :message="form.errors.description" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label>Due date</Label>
                            <DateTimeField
                                v-model="form.due_date"
                                :error="form.errors.due_date"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label>Assigned to</Label>
                            <UserCombobox
                                v-model="form.assigned_to"
                                :selected="currentUser"
                                none-label="Unassigned"
                                heading="Assign task"
                                :team-id="teamId"
                            />
                            <InputError :message="form.errors.assigned_to" />
                        </div>
                    </div>

                    <div class="grid items-start gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label>Reporter</Label>
                            <UserCombobox
                                v-model="form.created_by"
                                :selected="currentUser"
                                heading="Set reporter"
                                :team-id="teamId"
                            />
                            <InputError :message="form.errors.created_by" />
                        </div>

                        <TagSelector
                            :selected="selectedTags"
                            :available-tags="availableTags"
                            @update:selected="onTagsUpdated"
                        />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="isOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="
                                (!form.isDirty &&
                                    form.attachments.length === 0) ||
                                form.processing
                            "
                        >
                            <Spinner v-if="form.processing" />
                            <Plus v-else class="size-4" />
                            Add task
                        </Button>
                    </DialogFooter>
                </form>
            </div>
        </DialogContent>
    </Dialog>
</template>
