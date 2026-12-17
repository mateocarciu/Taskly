<?php

use App\Models\Column;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\UserService;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->user = User::factory()->create(['team_id' => $this->team->id]);
    TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $this->user->id]);
    $this->otherTeam = Team::factory()->create();
    $this->column = Column::create([
        'team_id' => $this->team->id,
        'name' => 'To Do',
        'order' => 1,
    ]);
});

describe('comments', function () {
    test('stores a comment on the task detail page', function () {
        $task = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $this->column->id,
        ]);

        $this->actingAs($this->user)
            ->post(route('tasks.comments.store', $task), [
                'body' => 'Progress is good, moving to review.',
            ])
            ->assertStatus(204);

        $this->assertDatabaseHas('task_comments', [
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'body' => 'Progress is good, moving to review.',
        ]);
    });

    test('prevents commenting on another team task', function () {
        $task = Task::factory()->create(['team_id' => $this->otherTeam->id]);

        $this->actingAs($this->user)
            ->post(route('tasks.comments.store', $task), [
                'body' => 'Should not be allowed.',
            ])
            ->assertStatus(403);
    });

    test('stores a reply to an existing task comment', function () {
        $task = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $this->column->id,
        ]);

        $parent = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'body' => 'Initial topic',
        ]);

        $this->actingAs($this->user)
            ->post(route('tasks.comments.store', $task), [
                'body' => 'This is a threaded reply.',
                'parent_id' => $parent->id,
            ])
            ->assertStatus(204);

        $this->assertDatabaseHas('task_comments', [
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'parent_id' => $parent->id,
            'body' => 'This is a threaded reply.',
        ]);
    });

    test('rejects replies that target comment from another task', function () {
        $task = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $this->column->id,
        ]);

        $otherTask = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $this->column->id,
        ]);

        $foreignParent = TaskComment::create([
            'task_id' => $otherTask->id,
            'user_id' => $this->user->id,
            'body' => 'Other task comment',
        ]);

        $this->actingAs($this->user)
            ->post(route('tasks.comments.store', $task), [
                'body' => 'Invalid reply target',
                'parent_id' => $foreignParent->id,
            ])
            ->assertSessionHasErrors('parent_id');
    });

    test('can fetch threaded replies via comments index route', function () {
        $task = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $this->column->id,
        ]);

        $parent = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'body' => 'Top level comment',
        ]);

        TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'parent_id' => $parent->id,
            'body' => 'Nested reply',
        ]);

        $this->actingAs($this->user)
            ->get(route('tasks.comments.index', $task))
            ->assertOk()
            ->assertJsonPath('comments.0.body', 'Top level comment')
            ->assertJsonPath('comments.0.replies.0.body', 'Nested reply');
    });

    test('sanitizes comment body to remove disallowed tags and attributes', function () {
        $task = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $this->column->id,
        ]);

        $this->actingAs($this->user)
            ->post(route('tasks.comments.store', $task), [
                'body' => '<p>Helpful comment</p><script>alert("xss")</script><a href="javascript:alert(1)">link</a>',
            ])
            ->assertStatus(204);

        $comment = TaskComment::query()->where('task_id', $task->id)->firstOrFail();

        expect($comment->body)->toContain('<p>Helpful comment</p>')
            ->and($comment->body)->not->toContain('<script>')
            ->and($comment->body)->not->toContain('javascript:');
    });

    test('keeps a deleted author\'s comments and the replies under them, without an author', function () {
        $task = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $this->column->id,
        ]);
        $author = User::factory()->create(['team_id' => $this->team->id]);
        TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $author->id]);

        $parent = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $author->id,
            'body' => 'Written before leaving',
        ]);
        TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'parent_id' => $parent->id,
            'body' => 'A reply that must survive',
        ]);

        app(UserService::class)->delete($author);

        $this->actingAs($this->user)
            ->get(route('tasks.comments.index', $task))
            ->assertOk()
            ->assertJsonPath('comments.0.body', 'Written before leaving')
            ->assertJsonPath('comments.0.user', null)
            ->assertJsonPath('comments.0.replies.0.body', 'A reply that must survive')
            ->assertJsonPath('comments.0.replies.0.user.id', $this->user->id);

        $this->put(route('tasks.comments.update', [$task, $parent]), ['body' => 'Hijacked'])
            ->assertForbidden();
        $this->delete(route('tasks.comments.destroy', [$task, $parent]))
            ->assertForbidden();
    });
});
