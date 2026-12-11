<?php

namespace App\Services;

use App\Jobs\NotifyTaskCommentStakeholders;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class CommentService
{
    /**
     * Root comments only: replies are nested under their parent.
     *
     * @return Collection<int, TaskComment>
     */
    public function listComments(Task $task): Collection
    {
        return $task->comments()
            ->whereNull('parent_id')
            ->with(['user:id,name', 'replies.user:id,name'])
            ->get();
    }

    /**
     * Notifies the task's assignee, creator and the replied-to author through a queued job.
     *
     * @param  array{body: string, parent_id?: ?int}  $data
     */
    public function createComment(Task $task, array $data, User $user): TaskComment
    {
        $comment = $task->comments()->create([
            'user_id' => $user->id,
            'parent_id' => $data['parent_id'] ?? null,
            'body' => $data['body'],
        ]);

        NotifyTaskCommentStakeholders::dispatch($task, $comment, $user);

        return $comment;
    }

    /**
     * @param  array{body: string}  $data
     */
    public function updateComment(TaskComment $comment, array $data): void
    {
        $comment->update([
            'body' => $data['body'],
        ]);
    }

    public function deleteComment(TaskComment $comment): void
    {
        $comment->delete();
    }
}
