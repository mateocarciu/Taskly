<?php

namespace App\Services;

use App\Models\Column;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class DashboardService
{
    /**
     * @return array{
     *     team: Team,
     *     team_member_count: int,
     *     columns: EloquentCollection<int, Column>,
     *     total_tasks: int,
     *     overdue_tasks: Collection<int, array{id: int, title: string, column_name: string, due_date: string|null, reason: string}>,
     *     due_today_tasks: Collection<int, array{id: int, title: string, column_name: string, due_date: string|null, reason: string}>,
     *     recent_tasks: Collection<int, array{id: int, title: string, column_name: string, assignee_name: string|null, due_date: string|null, comments_count: int}>,
     * }
     */
    public function stats(User $user): array
    {
        $team = Team::query()->findOrFail($user->team_id);

        return [
            'team' => $team,
            'team_member_count' => $this->teamMemberCount($team),
            'columns' => $this->columnsWithTaskCount($team),
            'total_tasks' => $this->teamTasks($team)->count(),
            'overdue_tasks' => $this->attentionTasks(
                $this->teamTasks($team)->whereDate('due_date', '<', today()),
                'Overdue',
            ),
            'due_today_tasks' => $this->attentionTasks(
                $this->teamTasks($team)->whereDate('due_date', today()),
                'Due today',
            ),
            'recent_tasks' => $this->recentTasks($team),
        ];
    }

    /**
     * Owners and admins can access every team, so they count as members even without a membership row.
     */
    private function teamMemberCount(Team $team): int
    {
        $memberIds = $team->memberships()->pluck('user_id');

        $privilegedCount = User::query()
            ->whereIn('role', ['owner', 'admin'])
            ->whereNotIn('id', $memberIds)
            ->count();

        return $memberIds->count() + $privilegedCount;
    }

    /**
     * @return EloquentCollection<int, Column>
     */
    private function columnsWithTaskCount(Team $team): EloquentCollection
    {
        return Column::query()
            ->where('team_id', $team->id)
            ->orderBy('order')
            ->withCount('tasks')
            ->get();
    }

    /**
     * @return Builder<Task>
     */
    private function teamTasks(Team $team): Builder
    {
        return Task::query()->where('team_id', $team->id);
    }

    /**
     * Tasks already in a "done" column never need attention.
     *
     * @param  Builder<Task>  $query
     * @return Collection<int, array{id: int, title: string, column_name: string, due_date: string|null, reason: string}>
     */
    private function attentionTasks(Builder $query, string $reason): Collection
    {
        return $query
            ->whereHas('column', fn (Builder $column) => $column->where('type', '!=', 'done'))
            ->whereNotNull('due_date')
            ->with(['column:id,name'])
            ->orderBy('due_date')
            ->get()
            ->map(fn (Task $task) => [
                'id' => $task->id,
                'title' => $task->title,
                'column_name' => $task->column?->name ?? 'Unassigned',
                'due_date' => $task->due_date?->toIso8601String(),
                'reason' => $reason,
            ]);
    }

    /**
     * @return Collection<int, array{id: int, title: string, column_name: string, assignee_name: string|null, due_date: string|null, comments_count: int}>
     */
    private function recentTasks(Team $team): Collection
    {
        return $this->teamTasks($team)
            ->with(['column:id,name', 'assignee:id,name'])
            ->withCount('comments')
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get()
            ->map(fn (Task $task) => [
                'id' => $task->id,
                'title' => $task->title,
                'column_name' => $task->column?->name ?? 'Unassigned',
                'assignee_name' => $task->assignee?->name,
                'due_date' => $task->due_date?->toIso8601String(),
                'comments_count' => $task->comments_count,
            ]);
    }
}
