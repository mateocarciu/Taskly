<?php

namespace App\Services;

use App\Jobs\NotifyTaskAssignee;
use App\Models\Attachment;
use App\Models\Column;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskCommented;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TaskService
{
    private const TASKS_PER_COLUMN_PAGE = 10;

    public function __construct(private readonly AttachmentService $attachmentService) {}

    /**
     * Each column carries the first page of its (filtered) tasks as its "tasks" relation.
     * The filtered assignee is resolved so the filter can name them without the
     * whole member list.
     *
     * @param  array{search?: ?string, assignee_id?: ?string, tag_ids?: ?list<int>, due_date?: ?string}  $filters
     * @return array{columns: Collection<int, Column>, tags: Collection<int, Tag>, filteredAssignee: ?User}
     */
    public function indexData(User $user, array $filters = []): array
    {
        $columns = Column::query()
            ->where('team_id', $user->team_id)
            ->orderBy('order')
            ->get();

        $columns->each(fn (Column $column) => $column->setRelation('tasks', $this->paginateColumnTasks($column, $filters)));

        return [
            'columns' => $columns,
            'tags' => Tag::query()->where('team_id', $user->team_id)->orderBy('name')->get(['id', 'name', 'color']),
            'filteredAssignee' => $this->filteredAssignee($user, $filters['assignee_id'] ?? null),
        ];
    }

    /**
     * @param  array{search?: ?string, assignee_id?: ?string, tag_ids?: ?list<int>, due_date?: ?string}  $filters
     * @return LengthAwarePaginator<int, Task>
     */
    public function paginateColumnTasks(Column $column, array $filters): LengthAwarePaginator
    {
        return $column->tasks()
            ->with([
                'creator:id,name',
                'assignee:id,name',
                'tags:id,name,color',
            ])
            ->filter($filters)
            ->orderBy('order')
            ->paginate(self::TASKS_PER_COLUMN_PAGE);
    }

    public function loadDetails(Task $task): Task
    {
        return $task->load([
            'column:id,name,type',
            'creator:id,name',
            'assignee:id,name',
            'tags:id,name,color',
            'attachments',
            'events.actor:id,name',
        ]);
    }

    /**
     * The task goes on top of the given column (or the team's first column), and
     * its "created" and "assigned" events are recorded. The assignee is notified
     * through a queued job.
     *
     * @param  array{title: string, description?: ?string, due_date?: ?string, created_by?: ?int, assigned_to?: ?int, tag_ids?: list<int>, column_id?: ?int, attachments?: list<UploadedFile>}  $data
     */
    public function createTask(array $data, User $user): Task
    {
        $columnId = $data['column_id'] ?? null;
        $tagIds = $data['tag_ids'] ?? null;
        $newFiles = $data['attachments'] ?? [];
        unset($data['column_id'], $data['tag_ids'], $data['attachments']);

        if (! $columnId) {
            $columnId = Column::where('team_id', $user->team_id)->orderBy('order')->value('id');
        }

        Task::where('column_id', $columnId)->increment('order');

        $columnName = Column::query()->where('id', $columnId)->value('name');

        $task = DB::transaction(function () use ($data, $user, $columnId, $columnName, $tagIds, $newFiles) {
            $task = Task::create([
                ...$data,
                'team_id' => $user->team_id,
                'created_by' => $data['created_by'] ?? $user->id,
                'column_id' => $columnId,
                'order' => 0,
                'column_updated_at' => now(),
            ]);

            $this->recordEvent($task, $user, 'created', [
                'column_id' => $columnId,
                'column_name' => $columnName,
            ]);

            if ($tagIds !== null) {
                $task->tags()->sync($tagIds);
            }

            if (! empty($task->assigned_to)) {
                $this->recordEvent($task, $user, 'assigned', [
                    'assigned_to' => $task->assigned_to,
                    'assigned_to_name' => $this->userName($task->assigned_to),
                ]);
            }

            $this->attachmentService->store($task, $newFiles, $user);

            return $task;
        });

        NotifyTaskAssignee::dispatch($task, $user);

        return $task;
    }

    /**
     * A change of assignee is recorded as an "assigned" event and notifies the
     * new assignee. Removed attachment ids are scoped to this task, so ids that
     * belong to other tasks (or teams) are ignored.
     *
     * @param  array{title?: string, description?: ?string, due_date?: ?string, created_by?: ?int, assigned_to?: ?int, tag_ids?: list<int>, attachments?: list<UploadedFile>, removed_attachment_ids?: list<string>}  $data
     */
    public function updateTask(Task $task, array $data, User $actor): void
    {
        $oldAssignedTo = $task->assigned_to;
        $tagIds = $data['tag_ids'] ?? null;
        $newFiles = $data['attachments'] ?? [];
        $removedIds = $data['removed_attachment_ids'] ?? [];
        unset($data['tag_ids'], $data['attachments'], $data['removed_attachment_ids']);

        if (! $task->update($data)) {
            return;
        }

        if ($tagIds !== null) {
            $task->tags()->sync($tagIds);
        }

        if (array_key_exists('assigned_to', $data) && $oldAssignedTo !== $task->assigned_to) {
            $this->recordEvent($task, $actor, 'assigned', [
                'assigned_to' => $task->assigned_to,
                'assigned_to_name' => $task->assigned_to ? $this->userName($task->assigned_to) : null,
                'previous_assigned_to' => $oldAssignedTo,
            ]);

            NotifyTaskAssignee::dispatch($task, $actor);
        }

        if (! empty($removedIds)) {
            $task->attachments()
                ->whereIn('id', $removedIds)
                ->get()
                ->each(fn (Attachment $attachment) => $this->attachmentService->delete($attachment));
        }

        $this->attachmentService->store($task, $newFiles, $actor);
    }

    /**
     * Moving to another column accumulates the time spent in the old column,
     * restarts the column timer and records a "moved" event.
     */
    public function updateSequence(Task $task, int $newColumnId, int $newOrder, User $actor): void
    {
        $oldColumnId = $task->column_id;
        $isDifferentColumn = $oldColumnId != $newColumnId;
        $columnNames = Column::query()
            ->whereIn('id', [$oldColumnId, $newColumnId])
            ->pluck('name', 'id');

        DB::transaction(function () use ($task, $newColumnId, $newOrder, $oldColumnId, $isDifferentColumn, $actor, $columnNames) {
            if ($isDifferentColumn) {
                $this->shiftForColumnChange($oldColumnId, $task->order, $newColumnId, $newOrder);
            } else {
                $this->shiftWithinColumn($newColumnId, $task->order, $newOrder);
            }

            $task->update([
                'column_id' => $newColumnId,
                'order' => $newOrder,
                ...($isDifferentColumn ? $this->columnTimerReset($task, $oldColumnId) : []),
            ]);

            if ($isDifferentColumn) {
                $this->recordEvent($task, $actor, 'moved', [
                    'from_column_id' => $oldColumnId,
                    'from_column_name' => $columnNames[$oldColumnId] ?? null,
                    'to_column_id' => $newColumnId,
                    'to_column_name' => $columnNames[$newColumnId] ?? null,
                ]);
            }
        });
    }

    /**
     * Also removes the task's notifications and its attachment files, which no
     * foreign key cascades. Files are deleted once the transaction has committed.
     */
    public function deleteTask(Task $task): void
    {
        $attachmentPaths = DB::transaction(function () use ($task) {
            DB::table('notifications')
                ->whereIn('type', [TaskAssigned::class, TaskCommented::class])
                ->where('data->task_id', $task->id)
                ->delete();

            $attachmentPaths = Attachment::deleteFor(Task::class, [$task->id]);

            $task->delete();

            return $attachmentPaths;
        });

        Storage::disk('local')->delete($attachmentPaths);
    }

    /**
     * Scoped to the user's team, so an id from another team never reveals a name.
     */
    private function filteredAssignee(User $user, ?string $assigneeId): ?User
    {
        if (! ctype_digit((string) $assigneeId)) {
            return null;
        }

        return User::inTeam($user->team_id)->whereKey((int) $assigneeId)->first(['id', 'name']);
    }

    private function shiftWithinColumn(int $columnId, int $oldOrder, int $newOrder): void
    {
        if ($oldOrder < $newOrder) {
            Task::where('column_id', $columnId)
                ->whereBetween('order', [$oldOrder + 1, $newOrder])
                ->decrement('order');
        } elseif ($oldOrder > $newOrder) {
            Task::where('column_id', $columnId)
                ->whereBetween('order', [$newOrder, $oldOrder - 1])
                ->increment('order');
        }
    }

    private function shiftForColumnChange(?int $oldColumnId, int $oldOrder, int $newColumnId, int $newOrder): void
    {
        Task::where('column_id', $oldColumnId)
            ->where('order', '>', $oldOrder)
            ->decrement('order');

        Task::where('column_id', $newColumnId)
            ->where('order', '>=', $newOrder)
            ->increment('order');
    }

    /**
     * @return array{time_spent_in_columns: array<int, int>, column_updated_at: Carbon}
     */
    private function columnTimerReset(Task $task, ?int $oldColumnId): array
    {
        $history = $task->time_spent_in_columns ?? [];
        $history[$oldColumnId] = ($history[$oldColumnId] ?? 0) + $task->secondsInCurrentColumn();

        return [
            'time_spent_in_columns' => $history,
            'column_updated_at' => now(),
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function recordEvent(Task $task, User $actor, string $type, array $metadata): void
    {
        $task->events()->create([
            'team_id' => $task->team_id,
            'actor_id' => $actor->id,
            'type' => $type,
            'metadata' => $metadata,
        ]);
    }

    private function userName(int $userId): ?string
    {
        return User::query()->where('id', $userId)->value('name');
    }
}
