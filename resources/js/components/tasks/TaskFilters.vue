<script setup lang="ts">
import TaskAssigneeFilter from '@/components/tasks/TaskAssigneeFilter.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import type {
    AssigneeFilterValue,
    Tag,
    TaskFilterQuery,
    TaskFilterState,
} from '@/types';
import type { UserLabel } from '@/types/users';
import { Calendar, Check, Search, Tag as TagIcon, X } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import { formatDate } from '@/composables/useDateFormatter';
import { Link } from '@inertiajs/vue3';

const props = defineProps<{
    filters: TaskFilterQuery;
    filteredAssignee: UserLabel | null;
    teamId: number | null;
    tags: Tag[];
}>();

const emit = defineEmits<{
    change: [filters: TaskFilterState];
}>();

const toAssigneeFilter = (
    value: TaskFilterQuery['assignee_id'],
): AssigneeFilterValue => {
    if (value === undefined || value === null || value === '') return '';
    if (value === 'unassigned') return 'unassigned';

    const id = Number(value);

    return Number.isInteger(id) && id > 0 ? id : '';
};

const localFilters = reactive<TaskFilterState>({
    search: '',
    assignee_id: '',
    tag_ids: [],
    due_date: '',
});

watch(
    () => props.filters,
    (newFilters) => {
        localFilters.search = newFilters?.search || '';
        localFilters.assignee_id = toAssigneeFilter(newFilters?.assignee_id);

        // The URL delivers ids as strings.
        localFilters.tag_ids = (newFilters?.tag_ids ?? []).map(Number);

        localFilters.due_date = newFilters?.due_date || '';
    },
    { immediate: true, deep: true },
);

const emitChange = () => {
    emit('change', { ...localFilters });
};

let searchTimeout: ReturnType<typeof setTimeout> | null = null;
const onSearchInput = () => {
    if (searchTimeout) clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        emitChange();
    }, 300);
};

const isTagSelected = (id: number) => localFilters.tag_ids.includes(id);

const toggleTag = (id: number) => {
    if (isTagSelected(id)) {
        localFilters.tag_ids = localFilters.tag_ids.filter((tid) => tid !== id);
    } else {
        localFilters.tag_ids.push(id);
    }
    emitChange();
};

const selectedTagsLabel = computed(() => {
    if (localFilters.tag_ids.length === 0) return 'All tags';
    if (localFilters.tag_ids.length === 1) {
        const tag = props.tags.find((t) => t.id === localFilters.tag_ids[0]);
        return tag ? tag.name : '1 tag';
    }
    return `${localFilters.tag_ids.length} tags`;
});

const selectDueDate = (val: string) => {
    localFilters.due_date = val;
    emitChange();
};

const isCustomDate = (val: string) => {
    return val !== '' && !['overdue', 'today', 'week', 'none'].includes(val);
};

const dueDateLabel = computed(() => {
    switch (localFilters.due_date) {
        case 'overdue':
            return 'Overdue';
        case 'today':
            return 'Due today';
        case 'week':
            return 'Due this week';
        case 'none':
            return 'No due date';
        case '':
            return 'Any due date';
        default:
            try {
                return formatDate(localFilters.due_date);
            } catch {
                return localFilters.due_date;
            }
    }
});

const clearFilters = () => {
    localFilters.search = '';
    localFilters.assignee_id = '';
    localFilters.tag_ids = [];
    localFilters.due_date = '';
    emitChange();
};

const hasActiveFilters = computed(() => {
    return (
        localFilters.search !== '' ||
        localFilters.assignee_id !== '' ||
        localFilters.tag_ids.length > 0 ||
        localFilters.due_date !== ''
    );
});
</script>

<template>
    <div class="flex flex-wrap items-center gap-3">
        <div class="relative w-full max-w-xs">
            <Search
                class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="localFilters.search"
                type="text"
                placeholder="Search tasks..."
                class="h-9 pl-9"
                @input="onSearchInput"
            />
        </div>

        <TaskAssigneeFilter
            v-model="localFilters.assignee_id"
            :selected="filteredAssignee"
            :team-id="teamId"
            @change="emitChange"
        />

        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    variant="outline"
                    size="sm"
                    class="h-9 gap-1.5 border-dashed"
                >
                    <TagIcon class="size-3.5 text-muted-foreground" />
                    <span>Tags:</span>
                    <span
                        v-if="localFilters.tag_ids.length > 0"
                        class="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-normal font-semibold text-primary"
                    >
                        {{ selectedTagsLabel }}
                    </span>
                    <span v-else class="font-normal text-muted-foreground">{{
                        selectedTagsLabel
                    }}</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent class="w-56" align="start">
                <DropdownMenuLabel>Filter by tags</DropdownMenuLabel>
                <DropdownMenuSeparator />
                <div
                    v-if="tags.length === 0"
                    class="px-2 py-4 text-center text-xs text-muted-foreground"
                >
                    No tags available
                </div>
                <template v-else>
                    <DropdownMenuItem
                        v-for="tag in tags"
                        :key="tag.id"
                        class="cursor-pointer gap-2"
                        @click.prevent="toggleTag(tag.id)"
                    >
                        <span
                            class="inline-block size-3 shrink-0 rounded-full"
                            :style="{ backgroundColor: tag.color }"
                        />
                        <span class="truncate">{{ tag.name }}</span>
                        <Check
                            v-if="isTagSelected(tag.id)"
                            class="ml-auto size-3.5 text-primary"
                        />
                    </DropdownMenuItem>
                </template>
                <DropdownMenuSeparator />
                <div class="px-2 py-1.5 text-xs text-muted-foreground">
                    <Link
                        href="/settings/tags"
                        class="flex items-center gap-1.5 font-medium text-primary hover:underline"
                    >
                        <TagIcon class="size-3" />
                        Manage tags
                    </Link>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>

        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    variant="outline"
                    size="sm"
                    class="h-9 gap-1.5 border-dashed"
                >
                    <Calendar class="size-3.5 text-muted-foreground" />
                    <span>Due:</span>
                    <span
                        v-if="localFilters.due_date !== ''"
                        class="font-normal text-foreground"
                        >{{ dueDateLabel }}</span
                    >
                    <span v-else class="font-normal text-muted-foreground">{{
                        dueDateLabel
                    }}</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent class="w-64" align="start">
                <DropdownMenuLabel>Filter by due date</DropdownMenuLabel>
                <DropdownMenuSeparator />

                <div
                    class="px-2 py-1 text-xs font-semibold text-muted-foreground"
                >
                    Custom Date
                </div>
                <div class="px-2 pt-0.5 pb-2">
                    <Input
                        type="date"
                        :model-value="
                            isCustomDate(localFilters.due_date)
                                ? localFilters.due_date
                                : ''
                        "
                        class="h-9"
                        @update:model-value="selectDueDate(String($event))"
                    />
                </div>

                <DropdownMenuSeparator />

                <div
                    class="px-2 py-1 text-xs font-semibold text-muted-foreground"
                >
                    Shortcuts
                </div>
                <DropdownMenuItem
                    class="cursor-pointer gap-2"
                    @click="selectDueDate('')"
                >
                    <span>Any due date</span>
                    <Check
                        v-if="localFilters.due_date === ''"
                        class="ml-auto size-3.5 text-primary"
                    />
                </DropdownMenuItem>
                <DropdownMenuItem
                    class="cursor-pointer gap-2 text-destructive focus:bg-destructive/10 focus:text-destructive"
                    @click="selectDueDate('overdue')"
                >
                    <span>Overdue</span>
                    <Check
                        v-if="localFilters.due_date === 'overdue'"
                        class="ml-auto size-3.5 text-destructive"
                    />
                </DropdownMenuItem>
                <DropdownMenuItem
                    class="cursor-pointer gap-2"
                    @click="selectDueDate('today')"
                >
                    <span>Due today</span>
                    <Check
                        v-if="localFilters.due_date === 'today'"
                        class="ml-auto size-3.5 text-primary"
                    />
                </DropdownMenuItem>
                <DropdownMenuItem
                    class="cursor-pointer gap-2"
                    @click="selectDueDate('week')"
                >
                    <span>Due this week</span>
                    <Check
                        v-if="localFilters.due_date === 'week'"
                        class="ml-auto size-3.5 text-primary"
                    />
                </DropdownMenuItem>
                <DropdownMenuItem
                    class="cursor-pointer gap-2"
                    @click="selectDueDate('none')"
                >
                    <span>No due date</span>
                    <Check
                        v-if="localFilters.due_date === 'none'"
                        class="ml-auto size-3.5 text-primary"
                    />
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>

        <Button
            v-if="hasActiveFilters"
            variant="ghost"
            size="sm"
            class="h-9 px-2.5 text-muted-foreground hover:text-foreground"
            @click="clearFilters"
        >
            Reset
            <X class="ml-1 size-3.5" />
        </Button>
    </div>
</template>
