<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { Column, Task } from '@/types';
import { router } from '@inertiajs/vue3';
import {
    Check,
    ChevronDown,
    GripVertical,
    MoreHorizontal,
    Pencil,
    Trash2,
    X,
} from '@lucide/vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import draggable from 'vuedraggable';
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog.vue';
import { usePaginatedList } from '@/composables/usePaginatedList';
import TaskItem from './TaskItem.vue';

const props = defineProps<{
    column: Column;
    filters: Record<string, any>;
    canManageColumns: boolean;
}>();

const emit = defineEmits<{
    edit: [task: Task];
}>();

const isEditingColumn = ref(false);
const actionsAnchor = ref<HTMLElement>();
const editName = ref(props.column.name);

const startEditColumn = () => {
    if (!props.canManageColumns) return;
    isEditingColumn.value = true;
};

const isDone = computed(() => props.column.type === 'done');

const {
    items: localTasks,
    pagination,
    isLoadingMore,
    loadMore: loadMoreTasks,
} = usePaginatedList(
    () => ({
        items: props.column.tasks,
        pagination: props.column.pagination,
    }),
    {
        urlForPage: (page) => {
            const params = new URLSearchParams();
            params.append('page', page.toString());

            if (props.filters.search) {
                params.append('search', props.filters.search);
            }
            if (props.filters.assignee_id) {
                params.append(
                    'assignee_id',
                    props.filters.assignee_id.toString(),
                );
            }
            if (props.filters.tag_ids) {
                const tagIds = Array.isArray(props.filters.tag_ids)
                    ? props.filters.tag_ids
                    : [props.filters.tag_ids];
                tagIds.forEach((id: any) => {
                    params.append('tag_ids[]', id.toString());
                });
            }
            if (props.filters.due_date) {
                params.append('due_date', props.filters.due_date);
            }

            return `/columns/${props.column.id}/tasks?${params.toString()}`;
        },
        errorMessage: 'Failed to load more tasks',
    },
);

const saveColumnName = () => {
    if (editName.value.trim() && editName.value !== props.column.name) {
        router.put(
            `/columns/${props.column.id}`,
            { name: editName.value },
            {
                preserveScroll: true,
                onSuccess: () => {
                    isEditingColumn.value = false;
                    toast.success('Column updated');
                },
            },
        );
    } else {
        isEditingColumn.value = false;
    }
};

const isDeleteColumnOpen = ref(false);

const deleteColumn = () => {
    isDeleteColumnOpen.value = false;
    router.delete(`/columns/${props.column.id}`, {
        preserveScroll: true,
        onSuccess: () => toast.success('Column deleted'),
        onError: (err) => {
            if (err.column) toast.error(err.column);
            else toast.error('Failed to delete column');
        },
    });
};

const onDragChange = (event: any) => {
    if (event.added || event.moved) {
        const item = event.added ? event.added.element : event.moved.element;
        const newIndex = event.added
            ? event.added.newIndex
            : event.moved.newIndex;

        router.put(
            `/tasks/${item.id}/sequence`,
            {
                column_id: props.column.id,
                order: newIndex,
            },
            { preserveScroll: true },
        );
    }
};
</script>

<template>
    <div
        class="flex w-[350px] shrink-0 flex-col rounded-xl bg-[color-mix(in_srgb,var(--muted)_40%,var(--background))]"
    >
        <div
            class="sticky top-0 z-10 flex items-center justify-between rounded-t-xl bg-[color-mix(in_srgb,var(--muted)_40%,var(--background))] px-4 pt-3 pb-3"
        >
            <div v-if="isEditingColumn" class="flex flex-1 items-center gap-2">
                <input
                    v-model="editName"
                    class="flex h-8 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm transition-colors focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none"
                    @keyup.enter="saveColumnName"
                    @blur="saveColumnName"
                    autoFocus
                />
                <Tooltip>
                    <TooltipTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            class="h-8 w-8 text-muted-foreground hover:bg-primary/10"
                            aria-label="Cancel rename"
                            @click="isEditingColumn = false"
                        >
                            <X class="size-3" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent>Cancel rename</TooltipContent>
                </Tooltip>
                <Tooltip>
                    <TooltipTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            class="h-8 w-8 text-green-600 hover:bg-green-100 dark:text-green-400 dark:hover:bg-green-900/20"
                            aria-label="Save column name"
                            @click="saveColumnName"
                        >
                            <Check class="size-3" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent>Save column name</TooltipContent>
                </Tooltip>
            </div>
            <h3
                v-else
                class="flex items-center font-semibold"
                @dblclick="startEditColumn"
            >
                <Tooltip v-if="canManageColumns">
                    <TooltipTrigger as-child>
                        <button
                            type="button"
                            class="column-drag-handle mr-1 rounded p-0.5 text-muted-foreground hover:cursor-grab hover:bg-accent hover:text-foreground active:cursor-grabbing"
                            aria-label="Drag to reorder column"
                        >
                            <GripVertical class="size-3" />
                        </button>
                    </TooltipTrigger>
                    <TooltipContent>Drag to reorder column</TooltipContent>
                </Tooltip>
                {{ column.name }}
                <span
                    class="ml-2 min-w-[20px] rounded-full bg-secondary px-1.5 py-0.5 text-center text-xs font-medium text-secondary-foreground"
                >
                    {{ column.pagination?.total }}
                </span>
                <Tooltip v-if="isDone">
                    <TooltipTrigger as-child>
                        <span
                            class="ml-2 inline-flex shrink-0"
                            role="img"
                            aria-label="Work items moved to this column are marked as done"
                        >
                            <Check
                                class="size-3.5 text-green-500 dark:text-green-400"
                            />
                        </span>
                    </TooltipTrigger>
                    <TooltipContent>
                        Work items moved to this column are marked as done
                    </TooltipContent>
                </Tooltip>
            </h3>

            <div
                v-if="!isEditingColumn && canManageColumns"
                ref="actionsAnchor"
            >
                <DropdownMenu>
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <DropdownMenuTrigger as-child>
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    class="h-6 w-6 text-muted-foreground"
                                    aria-label="Column actions"
                                >
                                    <MoreHorizontal class="size-3.5" />
                                </Button>
                            </DropdownMenuTrigger>
                        </TooltipTrigger>
                        <TooltipContent>Actions</TooltipContent>
                    </Tooltip>
                    <DropdownMenuContent
                        :reference="actionsAnchor"
                        align="end"
                        class="w-32"
                    >
                        <DropdownMenuItem @click="isEditingColumn = true">
                            <Pencil class="mr-2 size-3" />
                            <span>Rename</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            @click="isDeleteColumnOpen = true"
                            class="text-destructive focus:bg-destructive/10 focus:text-destructive"
                        >
                            <Trash2 class="mr-2 size-3" />
                            <span>Delete</span>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>

        <div class="no-scrollbar flex flex-1 flex-col px-3 pb-3">
            <draggable
                v-model="localTasks"
                group="tasks"
                item-key="id"
                class="flex min-h-[100px] flex-1 flex-col gap-3 pb-2"
                ghost-class="opacity-50"
                @change="onDragChange"
            >
                <template #item="{ element }">
                    <div class="cursor-grab active:cursor-grabbing">
                        <TaskItem
                            :task="element"
                            :is-done="props.column.type === 'done'"
                            @edit="emit('edit', $event)"
                        />
                    </div>
                </template>
            </draggable>
            <div
                v-if="isLoadingMore"
                class="flex justify-center p-3 opacity-80"
            >
                <Spinner class="size-4 text-muted-foreground" />
            </div>
            <div
                v-else-if="pagination?.has_more"
                class="flex justify-center p-2 opacity-80 transition-opacity hover:opacity-100"
            >
                <Button
                    variant="ghost"
                    size="sm"
                    class="h-8 w-full text-xs text-muted-foreground"
                    @click="loadMoreTasks"
                >
                    Load more tasks
                    <ChevronDown class="ml-1 size-3" />
                </Button>
            </div>
        </div>

        <ConfirmDeleteDialog
            v-model:open="isDeleteColumnOpen"
            title="Delete column"
            :description="`Are you sure you want to delete the &ldquo;${column.name}&rdquo; column? This action cannot be undone.`"
            @confirm="deleteColumn"
        />
    </div>
</template>

<style scoped>
.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>
