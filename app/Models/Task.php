<?php

namespace App\Models;

use App\Casts\CleanHtml;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'team_id',
        'column_id',
        'column_updated_at',
        'time_spent_in_columns',
        'order',
        'title',
        'description',
        'due_date',
        'created_by',
        'assigned_to',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'column_updated_at' => 'datetime',
            'due_date' => 'datetime',
            'time_spent_in_columns' => 'array',
            'description' => CleanHtml::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<Column, $this>
     */
    public function column(): BelongsTo
    {
        return $this->belongsTo(Column::class);
    }

    /**
     * @return HasMany<TaskComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('created_at');
    }

    /**
     * @return HasMany<TaskEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(TaskEvent::class)->orderBy('created_at');
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'task_tag');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('created_at');
    }

    /**
     * Seconds elapsed since the task entered its current column. Time spent in
     * previous visits of a column is kept separately in time_spent_in_columns.
     */
    public function secondsInCurrentColumn(): int
    {
        return $this->column_updated_at ? (int) abs($this->column_updated_at->diffInSeconds(now())) : 0;
    }

    /**
     * @param  Builder<Task>  $query
     * @param  array{search?: ?string, assignee_id?: ?string, tag_ids?: ?list<int>, due_date?: ?string}  $filters
     * @return Builder<Task>
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] ?? null, function (Builder $query, mixed $search) {
                $query->where(function (Builder $q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($filters['assignee_id'] ?? null, function (Builder $query, mixed $assigneeId) {
                $assigneeId === 'unassigned'
                    ? $query->whereNull('assigned_to')
                    : $query->where('assigned_to', $assigneeId);
            })
            ->when($filters['tag_ids'] ?? null, function (Builder $query, mixed $tagIds) {
                $query->whereHas('tags', fn (Builder $q) => $q->whereIn('tags.id', (array) $tagIds));
            })
            ->when($filters['due_date'] ?? null, fn (Builder $query, mixed $dueDate) => $this->applyDueDateFilter($query, (string) $dueDate));
    }

    /**
     * "overdue" ignores tasks already in a done column; any other unknown value is treated as an exact date.
     *
     * @param  Builder<Task>  $query
     */
    private function applyDueDateFilter(Builder $query, string $dueDate): void
    {
        match ($dueDate) {
            'overdue' => $query->whereDate('due_date', '<', now()->toDateString())
                ->whereDoesntHave('column', fn (Builder $q) => $q->where('type', 'done')),
            'today' => $query->whereDate('due_date', '=', now()->toDateString()),
            'week' => $query->whereBetween('due_date', [
                now()->startOfWeek()->toDateString(),
                now()->endOfWeek()->toDateString(),
            ]),
            'none' => $query->whereNull('due_date'),
            default => $query->whereDate('due_date', '=', $dueDate),
        };
    }
}
