<script setup lang="ts">
import KanbanBoard from '@/components/tasks/KanbanBoard.vue';
import TaskCreateDialog from '@/components/tasks/TaskCreateDialog.vue';
import TaskEditDialog from '@/components/tasks/TaskEditDialog.vue';
import TaskFilters from '@/components/tasks/TaskFilters.vue';
import TasksPageSkeleton from '@/components/tasks/TasksPageSkeleton.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { ensureMinimumDelay } from '@/lib/utils';
import { index } from '@/routes/tasks';
import type {
    AppPageProps,
    BreadcrumbItem,
    Column,
    Tag,
    Task,
    TaskFilterQuery,
    TaskFilterState,
} from '@/types';
import type { UserLabel } from '@/types/users';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps<{
    columns?: Column[];
    tags: Tag[];
    filters?: TaskFilterQuery;
    filteredAssignee: UserLabel | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Tasks',
        href: index().url,
    },
];

const isEditModalOpen = ref(false);
const taskToEdit = ref<Task | null>(null);
const localColumns = ref<Column[] | null>(null);
const startTime = Date.now();

const page = usePage<AppPageProps>();
// The board shows the user's current team, so people are searched in that team.
const teamId = computed(() => page.props.auth.user.team_id);
const taskIdFromUrl = computed(() => {
    if (typeof window === 'undefined') return null;
    const url = new URL(page.url, window.location.origin);
    const val = url.searchParams.get('id');
    return val ? parseInt(val, 10) : null;
});

const openTaskDetails = (task: Task) => {
    taskToEdit.value = task;
    isEditModalOpen.value = true;
};

const handleFilterChange = (newFilters: TaskFilterState) => {
    const query: Partial<TaskFilterState> = {};

    if (newFilters.search) query.search = newFilters.search;
    if (newFilters.assignee_id) query.assignee_id = newFilters.assignee_id;
    if (newFilters.tag_ids && newFilters.tag_ids.length > 0) {
        query.tag_ids = newFilters.tag_ids;
    }
    if (newFilters.due_date) query.due_date = newFilters.due_date;

    router.get(index().url, query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

watch(
    () => props.columns,
    async (newCols) => {
        if (newCols !== undefined) {
            await ensureMinimumDelay(startTime);
            localColumns.value = newCols;
        }
    },
    { immediate: true },
);

watch(
    taskIdFromUrl,
    (id) => {
        if (id) {
            let partialTask: Task | undefined;
            if (localColumns.value) {
                for (const col of localColumns.value) {
                    partialTask = col.tasks.find((t) => t.id === id);
                    if (partialTask) break;
                }
            }

            if (!taskToEdit.value || taskToEdit.value.id !== id) {
                taskToEdit.value = partialTask ?? ({ id } as Task);
            }
            isEditModalOpen.value = true;
        } else {
            isEditModalOpen.value = false;
        }
    },
    { immediate: true },
);

const handleOpenTaskEvent = (e: Event) => {
    const { taskId } = (e as CustomEvent<{ taskId: number }>).detail;

    let partialTask: Task | undefined;
    if (localColumns.value) {
        for (const col of localColumns.value) {
            partialTask = col.tasks.find((t) => t.id === taskId);
            if (partialTask) break;
        }
    }

    taskToEdit.value = partialTask ?? ({ id: taskId } as Task);
    isEditModalOpen.value = true;

    const url = new URL(window.location.href);
    url.searchParams.set('id', taskId.toString());
    window.history.replaceState(null, '', url.pathname + url.search);
};

onMounted(() => window.addEventListener('open-task', handleOpenTaskEvent));
onUnmounted(() => window.removeEventListener('open-task', handleOpenTaskEvent));

watch(isEditModalOpen, (isOpen) => {
    const url = new URL(window.location.href);
    if (isOpen && taskToEdit.value) {
        url.searchParams.set('id', taskToEdit.value.id.toString());
    } else {
        url.searchParams.delete('id');
    }
    window.history.replaceState(null, '', url.pathname + url.search);
});
</script>

<template>
    <Head title="Tasks" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-[calc(100svh-4rem)] flex-col gap-6 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-semibold">Tasks</h1>
                    <p class="text-sm text-muted-foreground">
                        Manage your team's tasks
                    </p>
                </div>
                <TaskCreateDialog :team-id="teamId" :available-tags="tags" />
            </div>

            <!-- Show skeleton only on the very first load when columns has not been resolved yet -->
            <TasksPageSkeleton v-if="!localColumns" />

            <template v-else>
                <TaskFilters
                    :filters="filters || {}"
                    :filtered-assignee="filteredAssignee"
                    :team-id="teamId"
                    :tags="tags"
                    @change="handleFilterChange"
                />

                <div class="min-h-0 flex-1 overflow-hidden">
                    <KanbanBoard
                        :columns="localColumns"
                        :filters="filters || {}"
                        @edit="openTaskDetails"
                    />
                </div>
            </template>

            <TaskEditDialog
                v-model:open="isEditModalOpen"
                :task="taskToEdit"
                :team-id="teamId"
                :available-tags="tags"
            />
        </div>
    </AppLayout>
</template>
