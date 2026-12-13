<?php

use App\Models\Attachment;
use App\Models\Column;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->user = User::factory()->create(['team_id' => $this->team->id]);
    TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $this->user->id]);
    $this->otherTeam = Team::factory()->create();
});

describe('index', function () {
    test('require auth', function () {
        $this->get(route('tasks.index'))
            ->assertRedirect(route('login'));
    });

    test('display tasks for the users team', function () {
        $column = Column::create(['team_id' => $this->team->id, 'name' => 'To Do', 'order' => 1]);
        $task = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $column->id,
        ]);

        $this->actingAs($this->user)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->component('Tasks')
                    ->loadDeferredProps(
                        fn ($reload) => $reload
                            ->has('columns', 1)
                            ->where('columns.0.id', $column->id)
                            ->has('columns.0.tasks', 1)
                            ->where('columns.0.tasks.0.id', $task->id)
                    )
            );
    });

    test('loads creator relationship with tasks', function () {
        $column = Column::create(['team_id' => $this->team->id, 'name' => 'To Do', 'order' => 1]);
        $creator = User::factory()->create(['team_id' => $this->team->id]);
        $task = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $column->id,
            'created_by' => $creator->id,
        ]);

        $this->actingAs($this->user)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->component('Tasks')
                    ->loadDeferredProps(
                        fn ($reload) => $reload
                            ->has('columns', 1)
                            ->has('columns.0.tasks', 1)
                            ->where('columns.0.tasks.0.creator.id', $creator->id)
                            ->where('columns.0.tasks.0.creator.name', $creator->name)
                    )
            );
    });

    test('can filter tasks by assignee, search keyword, and due date', function () {
        $column = Column::create(['team_id' => $this->team->id, 'name' => 'To Do', 'order' => 1]);

        $assignee = User::factory()->create(['team_id' => $this->team->id]);

        $task1 = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $column->id,
            'title' => 'Searchable query one',
            'assigned_to' => $assignee->id,
            'due_date' => now()->addDays(5),
        ]);

        $task2 = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $column->id,
            'title' => 'Unrelated task',
            'assigned_to' => null,
            'due_date' => null,
        ]);

        // Test search filter
        $this->actingAs($this->user)
            ->get(route('tasks.index', ['search' => 'query']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('columns.0.tasks', 1)
                    ->where('columns.0.tasks.0.id', $task1->id)
                )
            );

        // Test assignee filter
        $this->actingAs($this->user)
            ->get(route('tasks.index', ['assignee_id' => $assignee->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('columns.0.tasks', 1)
                    ->where('columns.0.tasks.0.id', $task1->id)
                )
            );

        // Test unassigned filter
        $this->actingAs($this->user)
            ->get(route('tasks.index', ['assignee_id' => 'unassigned']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('columns.0.tasks', 1)
                    ->where('columns.0.tasks.0.id', $task2->id)
                )
            );

        // Test custom date filter
        $customDateString = now()->addDays(5)->toDateString();
        $this->actingAs($this->user)
            ->get(route('tasks.index', ['due_date' => $customDateString]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps(fn ($reload) => $reload
                    ->has('columns.0.tasks', 1)
                    ->where('columns.0.tasks.0.id', $task1->id)
                )
            );
    });

    test('does not send the team member list', function () {
        $this->actingAs($this->user)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Tasks')
                ->missing('teamMembers')
                ->where('filteredAssignee', null)
            );
    });

    test('names the filtered assignee', function () {
        $assignee = User::factory()->create(['team_id' => $this->team->id, 'role' => 'member']);
        TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $assignee->id]);

        $this->actingAs($this->user)
            ->get(route('tasks.index', ['assignee_id' => $assignee->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filteredAssignee', ['id' => $assignee->id, 'name' => $assignee->name])
            );
    });

    test('does not name a filtered assignee from another team', function () {
        $outsider = User::factory()->create(['team_id' => $this->otherTeam->id, 'role' => 'member']);
        TeamMembership::create(['team_id' => $this->otherTeam->id, 'user_id' => $outsider->id]);

        $this->actingAs($this->user)
            ->get(route('tasks.index', ['assignee_id' => $outsider->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('filteredAssignee', null));
    });

    test('does not resolve a filtered assignee for the unassigned filter', function () {
        $this->actingAs($this->user)
            ->get(route('tasks.index', ['assignee_id' => 'unassigned']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('filteredAssignee', null));
    });
});

describe('show', function () {
    test('returns full task details for the same team', function () {
        $column = Column::create(['team_id' => $this->team->id, 'name' => 'To Do', 'order' => 1]);
        $task = Task::factory()->create([
            'team_id' => $this->team->id,
            'column_id' => $column->id,
            'created_by' => $this->user->id,
        ]);

        TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'body' => 'First comment',
        ]);

        $this->actingAs($this->user)
            ->get(route('tasks.show', $task))
            ->assertOk()
            ->assertJsonPath('id', $task->id)
            ->assertJsonPath('creator.id', $this->user->id);
    });

    test('forbids showing a task from another team', function () {
        $task = Task::factory()->create(['team_id' => $this->otherTeam->id]);

        $this->actingAs($this->user)
            ->get(route('tasks.show', $task))
            ->assertStatus(403);
    });
});

describe('store', function () {
    beforeEach(function () {
        Column::create([
            'team_id' => $this->team->id,
            'name' => 'To Do',
            'order' => 1,
        ]);
    });

    test('creates a task for the user team', function () {
        $taskData = [
            'title' => 'New task',
            'due_date' => now()->addDays(7)->format('Y-m-d H:i:s'),
        ];

        $this->actingAs($this->user)
            ->post(route('tasks.store'), $taskData)
            ->assertRedirect(route('tasks.index'));

        $this->assertDatabaseHas('tasks', [
            'title' => 'New task',
            'team_id' => $this->team->id,
        ]);
    });

    test('automatically assigns created_by to the authenticated user', function () {
        $taskData = [
            'title' => 'New task',
            'due_date' => now()->addDays(7)->format('Y-m-d H:i:s'),
        ];

        $this->actingAs($this->user)
            ->post(route('tasks.store'), $taskData)
            ->assertRedirect(route('tasks.index'));

        $this->assertDatabaseHas('tasks', [
            'title' => 'New task',
            'created_by' => $this->user->id,
        ]);

        $task = Task::query()->where('title', 'New task')->firstOrFail();

        $this->assertDatabaseHas('task_events', [
            'task_id' => $task->id,
            'team_id' => $this->team->id,
            'actor_id' => $this->user->id,
            'type' => 'created',
        ]);
    });

    test('rejects an assignee or creator outside the user team', function () {
        $outsider = User::factory()->create(['team_id' => $this->otherTeam->id]);
        TeamMembership::create(['team_id' => $this->otherTeam->id, 'user_id' => $outsider->id]);

        $this->actingAs($this->user)
            ->post(route('tasks.store'), [
                'title' => 'New task',
                'assigned_to' => $outsider->id,
                'created_by' => $outsider->id,
            ])
            ->assertSessionHasErrors([
                'assigned_to' => 'The selected user is not part of this team.',
                'created_by' => 'The selected user is not part of this team.',
            ]);

        $this->assertDatabaseMissing('tasks', ['title' => 'New task']);
    });

    test('validates required fields', function () {
        $this->actingAs($this->user)
            ->post(route('tasks.store'), [])
            ->assertSessionHasErrors(['title']);
    });

    test('can create a task with a description', function () {
        $taskData = [
            'title' => 'New task with description',
            'description' => 'This is a detailed narrative.',
        ];

        $this->actingAs($this->user)
            ->post(route('tasks.store'), $taskData)
            ->assertRedirect(route('tasks.index'));

        $this->assertDatabaseHas('tasks', [
            'title' => 'New task with description',
            'description' => 'This is a detailed narrative.',
        ]);
    });

    test('sanitizes task description to remove disallowed tags and attributes', function () {
        $taskData = [
            'title' => 'Task with malicious html',
            'description' => '<p>Valid text</p><script>alert("xss")</script><img src="x" onerror="alert(1)">',
        ];

        $this->actingAs($this->user)
            ->post(route('tasks.store'), $taskData)
            ->assertRedirect(route('tasks.index'));

        $task = Task::query()->where('title', 'Task with malicious html')->firstOrFail();

        expect($task->description)->toContain('<p>Valid text</p>')
            ->and($task->description)->not->toContain('<script>')
            ->and($task->description)->not->toContain('onerror');
    });
});

describe('update', function () {
    test('updates a task owned by the team', function () {
        $task = Task::factory()->create(['team_id' => $this->team->id]);

        $this->actingAs($this->user)
            ->put(route('tasks.update', $task), [
                'title' => 'Updated title',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Updated title',
        ]);
    });

    test('cannot update a task from another team', function () {
        $task = Task::factory()->create(['team_id' => $this->otherTeam->id]);

        $this->actingAs($this->user)
            ->put(route('tasks.update', $task), ['title' => 'Test'])
            ->assertStatus(403);

        $this->assertDatabaseMissing('tasks', [
            'id' => $task->id,
            'title' => 'Test',
        ]);
    });

    test('updates a task description', function () {
        $task = Task::factory()->create(['team_id' => $this->team->id]);

        $this->actingAs($this->user)
            ->put(route('tasks.update', $task), [
                'description' => 'Updated description detail.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'description' => 'Updated description detail.',
        ]);
    });

    test('removes attachments of the task being updated', function () {
        Storage::fake('local');
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $attachment = taskAttachment($task, $this->user);

        $this->actingAs($this->user)
            ->put(route('tasks.update', $task), [
                'title' => 'Cleanup',
                'removed_attachment_ids' => [$attachment->id],
            ])
            ->assertRedirect();

        expect(Attachment::find($attachment->id))->toBeNull();
        Storage::disk('local')->assertMissing($attachment->path);
    });

    test('cannot remove an attachment of another team task through removed_attachment_ids', function () {
        Storage::fake('local');
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $foreignTask = Task::factory()->create(['team_id' => $this->otherTeam->id]);
        $foreignAttachment = taskAttachment($foreignTask, User::factory()->create());

        $this->actingAs($this->user)
            ->put(route('tasks.update', $task), [
                'title' => 'Sneaky',
                'removed_attachment_ids' => [$foreignAttachment->id],
            ])
            ->assertRedirect();

        expect(Attachment::find($foreignAttachment->id))->not->toBeNull();
        Storage::disk('local')->assertExists($foreignAttachment->path);
    });

    test('records assigned event when assignment changes', function () {
        $task = Task::factory()->create([
            'team_id' => $this->team->id,
            'assigned_to' => null,
        ]);
        $assignee = User::factory()->create(['team_id' => $this->team->id]);
        TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $assignee->id]);

        $this->actingAs($this->user)
            ->put(route('tasks.update', $task), [
                'assigned_to' => $assignee->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('task_events', [
            'task_id' => $task->id,
            'team_id' => $this->team->id,
            'actor_id' => $this->user->id,
            'type' => 'assigned',
        ]);
    });
});

describe('destroy', function () {
    test('deletes a task owned by the users team', function () {
        $task = Task::factory()->create(['team_id' => $this->team->id]);

        $this->actingAs($this->user)
            ->delete(route('tasks.destroy', $task))
            ->assertRedirect();

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    });

    test('deleting a task deletes its attachments and their files', function () {
        Storage::fake('local');
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $attachment = taskAttachment($task, $this->user);

        $this->actingAs($this->user)
            ->delete(route('tasks.destroy', $task))
            ->assertRedirect();

        expect(Attachment::find($attachment->id))->toBeNull();
        Storage::disk('local')->assertMissing($attachment->path);
    });

    test('cannot delete a task from another team', function () {
        $task = Task::factory()->create(['team_id' => $this->otherTeam->id]);

        $this->actingAs($this->user)
            ->delete(route('tasks.destroy', $task))
            ->assertStatus(403);

        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
    });
});

describe('comments', function () {
    test('can store a comment on a task', function () {
        $task = Task::factory()->create(['team_id' => $this->team->id]);

        $this->actingAs($this->user)
            ->post(route('tasks.comments.store', $task), [
                'body' => 'Test comment body',
            ])
            ->assertStatus(204);

        $this->assertDatabaseHas('task_comments', [
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'body' => 'Test comment body',
        ]);
    });

    test('can list comments of a task', function () {
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $comment = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'body' => 'Listing comment body',
        ]);

        $this->actingAs($this->user)
            ->get(route('tasks.comments.index', $task))
            ->assertOk()
            ->assertJsonPath('comments.0.id', $comment->id)
            ->assertJsonPath('comments.0.body', 'Listing comment body');
    });

    test('can update owned comment', function () {
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $comment = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'body' => 'Original body',
        ]);

        $this->actingAs($this->user)
            ->put(route('tasks.comments.update', [$task, $comment]), [
                'body' => 'Updated body',
            ])
            ->assertStatus(204);

        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'body' => 'Updated body',
        ]);
    });

    test('cannot update another users comment', function () {
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $otherUser = User::factory()->create(['team_id' => $this->team->id]);
        $comment = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $otherUser->id,
            'body' => 'Original body',
        ]);

        $this->actingAs($this->user)
            ->put(route('tasks.comments.update', [$task, $comment]), [
                'body' => 'Updated body',
            ])
            ->assertStatus(403);

        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
            'body' => 'Original body',
        ]);
    });

    test('can delete owned comment', function () {
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $comment = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'body' => 'Comment to delete',
        ]);

        $this->actingAs($this->user)
            ->delete(route('tasks.comments.destroy', [$task, $comment]))
            ->assertStatus(204);

        $this->assertDatabaseMissing('task_comments', [
            'id' => $comment->id,
        ]);
    });

    test('cannot delete another users comment', function () {
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $otherUser = User::factory()->create(['team_id' => $this->team->id]);
        $comment = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $otherUser->id,
            'body' => 'Comment to delete',
        ]);

        $this->actingAs($this->user)
            ->delete(route('tasks.comments.destroy', [$task, $comment]))
            ->assertStatus(403);

        $this->assertDatabaseHas('task_comments', [
            'id' => $comment->id,
        ]);
    });
});

describe('attachments', function () {
    test('svg task attachments are served as downloads, never inline', function () {
        Storage::fake('local');
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $attachment = taskAttachment($task, $this->user, 'diagram.svg', 'image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $response = $this->actingAs($this->user)
            ->get(route('attachments.show', $attachment->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        expect($response->headers->get('Content-Disposition'))->toStartWith('attachment;')
            ->toContain('diagram.svg');
    });

    test('svg uploads are rejected when creating a task', function () {
        Storage::fake('local');
        Column::create(['team_id' => $this->team->id, 'name' => 'To Do', 'order' => 1]);
        $svg = UploadedFile::fake()->createWithContent('diagram.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->actingAs($this->user)
            ->post(route('tasks.store'), [
                'title' => 'With svg',
                'attachments' => [$svg],
            ])
            ->assertSessionHasErrors('attachments.0');

        $this->assertDatabaseMissing('tasks', ['title' => 'With svg']);
        expect(Attachment::query()->count())->toBe(0);
    });

    test('svg uploads are rejected when updating a task', function () {
        Storage::fake('local');
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $svg = UploadedFile::fake()->createWithContent('diagram.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $this->actingAs($this->user)
            ->put(route('tasks.update', $task), [
                'title' => 'With svg',
                'attachments' => [$svg],
            ])
            ->assertSessionHasErrors('attachments.0');

        expect($task->attachments()->count())->toBe(0);
    });

    test('png task attachments are served inline', function () {
        Storage::fake('local');
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $attachment = taskAttachment($task, $this->user, 'shot.png', 'image/png');

        $response = $this->actingAs($this->user)
            ->get(route('attachments.show', $attachment->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Security-Policy', 'sandbox');

        expect($response->headers->get('Content-Disposition'))->toStartWith('inline;');
    });

    test('task attachments can be deleted by team members but not by outsiders', function () {
        Storage::fake('local');
        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $attachment = taskAttachment($task, $this->user);
        $outsider = User::factory()->create(['team_id' => $this->otherTeam->id]);
        TeamMembership::create(['team_id' => $this->otherTeam->id, 'user_id' => $outsider->id]);

        $this->actingAs($outsider)
            ->deleteJson(route('attachments.destroy', $attachment->id))
            ->assertForbidden();

        $this->actingAs($this->user)
            ->deleteJson(route('attachments.destroy', $attachment->id))
            ->assertNoContent();

        expect(Attachment::find($attachment->id))->toBeNull();
        Storage::disk('local')->assertMissing($attachment->path);
    });
});

function taskAttachment(Task $task, User $uploader, string $filename = 'brief.pdf', string $mimeType = 'application/pdf', string $content = 'file'): Attachment
{
    $path = 'attachments/'.Str::uuid().'-'.$filename;
    Storage::disk('local')->put($path, $content);

    return $task->attachments()->create([
        'user_id' => $uploader->id,
        'path' => $path,
        'filename' => $filename,
        'mime_type' => $mimeType,
        'size' => strlen($content),
    ]);
}
