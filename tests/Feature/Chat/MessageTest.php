<?php

use App\Events\ConversationUpdated;
use App\Events\MessageDeleted;
use App\Events\MessageSent;
use App\Events\MessageUpdated;
use App\Events\ReactionToggled;
use App\Events\UserTyping;
use App\Models\Attachment;
use App\Models\Message;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->user = User::factory()->create(['team_id' => $this->team->id]);
    TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $this->user->id]);

    $this->colleague = User::factory()->create(['team_id' => $this->team->id]);
    TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $this->colleague->id]);

    $this->member = User::factory()->create(['team_id' => $this->team->id]);
    TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $this->member->id]);

    $this->otherTeam = Team::factory()->create();
    $this->outsider = User::factory()->create(['team_id' => $this->otherTeam->id]);
    TeamMembership::create(['team_id' => $this->otherTeam->id, 'user_id' => $this->outsider->id]);

    $this->chat = app(ChatService::class);

    // $this->user is the group admin (creator); colleague and member are regular members.
    $this->group = $this->chat->createConversation([
        'type' => 'group',
        'name' => 'Launch squad',
        'user_ids' => [$this->colleague->id, $this->member->id],
    ], $this->user);
});

function chatMessage(int $conversationId, User $author, string $body, array $attributes = []): Message
{
    return Message::create([
        'conversation_id' => $conversationId,
        'user_id' => $author->id,
        'body' => $body,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $data
 */
function sendMessage(User $author, array $data): TestResponse
{
    return test()->actingAs($author)->postJson(route('conversations.messages.store', test()->group), $data);
}

/**
 * @param  list<UploadedFile>  $attachments
 * @param  array<string, mixed>  $data
 */
function uploadMessage(User $author, array $attachments, array $data = []): TestResponse
{
    return test()->actingAs($author)->post(route('conversations.messages.store', test()->group), [
        ...$data,
        'attachments' => $attachments,
    ], ['Accept' => 'application/json']);
}

/**
 * @return list<string>
 */
function broadcastChannelNames(ConversationUpdated $event): array
{
    return collect($event->broadcastOn())->map(fn ($channel) => $channel->name)->sort()->values()->all();
}

/**
 * @return list<string>
 */
function groupParticipantChannels(): array
{
    return collect([test()->user, test()->colleague, test()->member])
        ->map(fn (User $u) => 'private-user.'.$u->id)
        ->sort()
        ->values()
        ->all();
}

describe('index', function () {
    test('returns the latest page in ascending order and walks back with the before cursor', function () {
        $messages = collect(range(1, ChatService::MESSAGES_PER_PAGE + 10))
            ->map(fn (int $i) => chatMessage($this->group->id, $this->colleague, "Message {$i}"));

        $allIds = $this->group->messages()->orderBy('id')->pluck('id')->all();

        $firstPage = $this->actingAs($this->user)
            ->getJson(route('conversations.messages.index', $this->group))
            ->assertOk()
            ->assertJsonCount(ChatService::MESSAGES_PER_PAGE, 'data')
            ->assertJsonPath('pagination.has_more', true);

        $firstIds = collect($firstPage->json('data'))->pluck('id');
        $expected = $messages->pluck('id')->slice(-ChatService::MESSAGES_PER_PAGE)->values()->all();

        expect($firstIds->all())->toBe($expected)
            ->and($firstPage->json('pagination.next_cursor'))->toBe($expected[0]);

        $secondPage = $this->actingAs($this->user)
            ->getJson(route('conversations.messages.index', [
                'conversation' => $this->group,
                'before' => $firstPage->json('pagination.next_cursor'),
            ]))
            ->assertOk()
            ->assertJsonPath('pagination.has_more', false)
            ->assertJsonPath('pagination.next_cursor', null);

        $secondIds = collect($secondPage->json('data'))->pluck('id');

        expect($secondIds->all())->toBe($secondIds->sort()->values()->all())
            ->and($secondIds->intersect($firstIds))->toBeEmpty()
            ->and($secondIds->last())->toBeLessThan($firstIds->first())
            ->and($secondIds->concat($firstIds)->all())->toBe($allIds)
            ->and($secondIds->first())->toBe($allIds[0])
            ->and($messages->first()->id)->toBe($allIds[1]);
    });

    test('shows deleted messages as hidden placeholders without leaking them through replies', function () {
        $parent = chatMessage($this->group->id, $this->colleague, 'Secret parent');
        $reply = chatMessage($this->group->id, $this->user, 'Reply', ['parent_id' => $parent->id]);

        $this->actingAs($this->colleague)
            ->deleteJson(route('conversations.messages.destroy', [$this->group, $parent]))
            ->assertNoContent();

        $data = collect($this->actingAs($this->user)
            ->getJson(route('conversations.messages.index', $this->group))
            ->assertOk()
            ->json('data'));

        $deletedParent = $data->firstWhere('id', $parent->id);
        $replyData = $data->firstWhere('id', $reply->id);

        expect($deletedParent['body'])->toBe('')
            ->and($deletedParent['deleted_at'])->not->toBeNull()
            ->and($deletedParent['attachments'])->toBe([])
            ->and($deletedParent['reactions'])->toBe([])
            ->and($replyData['reply_to']['id'])->toBe($parent->id)
            ->and($replyData['reply_to']['deleted'])->toBeTrue()
            ->and($replyData['reply_to']['body'])->toBeNull()
            ->and($replyData['reply_to']['user']['id'])->toBe($this->colleague->id);
    });
});

describe('store', function () {
    test('sends a text message and broadcasts it to every participant sidebar', function () {
        Event::fake([MessageSent::class, ConversationUpdated::class]);

        sendMessage($this->user, ['body' => '  Hello team  '])
            ->assertCreated()
            ->assertJsonPath('body', 'Hello team')
            ->assertJsonPath('type', 'text')
            ->assertJsonPath('parent_id', null)
            ->assertJsonPath('reply_to', null)
            ->assertJsonPath('user.id', $this->user->id);

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $this->group->id,
            'user_id' => $this->user->id,
            'body' => 'Hello team',
            'type' => 'text',
        ]);

        Event::assertDispatched(MessageSent::class);
        Event::assertDispatched(ConversationUpdated::class, fn (ConversationUpdated $event) => $event->conversationId === $this->group->id
            && broadcastChannelNames($event) === groupParticipantChannels());
        Event::assertDispatched(ConversationUpdated::class, fn (ConversationUpdated $event) => $event->kind === 'created'
            && $event->broadcastWith()['kind'] === 'created'
            && $event->broadcastWith()['latest_message']['body'] === 'Hello team');
    });

    test('sends inline replies carrying a plain text snippet of the parent', function () {
        Storage::fake('local');

        $parent = chatMessage($this->group->id, $this->colleague, "Can someone \n  review the PR?");
        $markup = chatMessage($this->group->id, $this->colleague, 'Use <b>bold</b> &amp; <i>care</i>');
        $long = chatMessage($this->group->id, $this->colleague, str_repeat('a', 200));
        $fileOnlyId = uploadMessage($this->colleague, [UploadedFile::fake()->create('report.pdf', 10, 'application/pdf')])
            ->assertCreated()
            ->json('id');

        $reply = fn (int $parentId) => sendMessage($this->user, ['body' => 'On it!', 'parent_id' => $parentId])
            ->assertCreated();

        $reply($parent->id)
            ->assertJsonPath('parent_id', $parent->id)
            ->assertJsonPath('reply_to.id', $parent->id)
            ->assertJsonPath('reply_to.body', 'Can someone review the PR?')
            ->assertJsonPath('reply_to.deleted', false)
            ->assertJsonPath('reply_to.has_attachments', false)
            ->assertJsonPath('reply_to.user.id', $this->colleague->id)
            ->assertJsonPath('reply_to.user.name', $this->colleague->name);

        $reply($markup->id)->assertJsonPath('reply_to.body', 'Use <b>bold</b> &amp; <i>care</i>');
        $reply($long->id)->assertJsonPath('reply_to.body', str_repeat('a', 120).'...');
        $reply($fileOnlyId)->assertJsonPath('reply_to.has_attachments', true);
    });

    test('stores attachments, typing file only messages as file and mixed ones as text', function () {
        Storage::fake('local');

        $response = uploadMessage($this->user, [
            UploadedFile::fake()->create('spec.pdf', 120, 'application/pdf'),
            UploadedFile::fake()->image('mockup.png'),
        ])
            ->assertCreated()
            ->assertJsonPath('type', 'file')
            ->assertJsonPath('body', '')
            ->assertJsonCount(2, 'attachments')
            ->assertJsonPath('attachments.0.filename', 'spec.pdf');

        $message = Message::findOrFail($response->json('id'));

        expect($message->attachments)->toHaveCount(2);

        $message->attachments->each(function (Attachment $attachment) {
            expect($attachment->user_id)->toBe($this->user->id);
            Storage::disk('local')->assertExists($attachment->path);
        });

        uploadMessage($this->user, [UploadedFile::fake()->create('notes.txt', 1, 'text/plain')], ['body' => 'See attached'])
            ->assertCreated()
            ->assertJsonPath('type', 'text')
            ->assertJsonCount(1, 'attachments');
    });

    test('rejects attachment types that could carry active content', function (string $filename, string $mimeType, string $content) {
        Storage::fake('local');

        uploadMessage($this->user, [UploadedFile::fake()->createWithContent($filename, $content)->mimeType($mimeType)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachments.0');

        expect(Message::where('conversation_id', $this->group->id)->where('type', 'file')->exists())->toBeFalse();
    })->with([
        'html' => ['page.html', 'text/html', '<html><body><script>alert(1)</script></body></html>'],
        'svg' => ['logo.svg', 'image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
        'xml' => ['data.xml', 'application/xml', '<?xml version="1.0"?><root/>'],
        'javascript' => ['app.js', 'text/javascript', 'alert(1)'],
        'html disguised as text' => ['notes.txt', 'text/html', '<html><body><script>alert(1)</script></body></html>'],
        'text renamed to html' => ['page.html', 'text/plain', 'just text'],
    ]);

    test('accepts common document and archive attachments', function (string $filename, string $mimeType) {
        Storage::fake('local');

        uploadMessage($this->user, [UploadedFile::fake()->create($filename, 4, $mimeType)])->assertCreated();
    })->with([
        'docx' => ['plan.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xlsx' => ['budget.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'csv' => ['export.csv', 'text/csv'],
        'markdown' => ['README.md', 'text/markdown'],
        'zip' => ['bundle.zip', 'application/zip'],
        'webp' => ['photo.webp', 'image/webp'],
    ]);
});

describe('attachments', function () {
    test('serves attachments to participants with an explicit type and without sniffing', function (Closure $file, string $contentType, string $disposition, string $filename, ?string $csp) {
        Storage::fake('local');

        $attachmentId = uploadMessage($this->colleague, [$file()])->json('attachments.0.id');

        $response = $this->actingAs($this->user)
            ->get(route('attachments.show', $attachmentId))
            ->assertOk()
            ->assertHeader('Content-Type', $contentType)
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $csp === null
            ? $response->assertHeaderMissing('Content-Security-Policy')
            : $response->assertHeader('Content-Security-Policy', $csp);

        expect($response->headers->get('Content-Disposition'))->toStartWith($disposition)
            ->toContain($filename);
    })->with([
        'image inline and sandboxed' => [fn () => UploadedFile::fake()->image('mockup.png'), 'image/png', 'inline;', 'mockup.png', 'sandbox'],
        'pdf inline' => [fn () => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'), 'application/pdf', 'inline;', 'brief.pdf', null],
        'other file as a download' => [fn () => UploadedFile::fake()->create('meeting notes.txt', 1, 'text/plain'), 'application/octet-stream', 'attachment;', 'meeting notes.txt', null],
    ]);

    test('chat attachments cannot be deleted individually, even by the message author', function () {
        Storage::fake('local');

        $attachmentId = uploadMessage($this->colleague, [UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')])
            ->json('attachments.0.id');

        foreach ([$this->colleague, $this->user, $this->member] as $actor) {
            $this->actingAs($actor)
                ->deleteJson(route('attachments.destroy', $attachmentId))
                ->assertForbidden();
        }

        $attachment = Attachment::find($attachmentId);

        expect($attachment)->not->toBeNull();
        Storage::disk('local')->assertExists($attachment->path);
    });
});

describe('update', function () {
    test('the author can edit the latest message, updating every participant sidebar', function () {
        Event::fake([MessageUpdated::class, ConversationUpdated::class]);
        $message = chatMessage($this->group->id, $this->user, 'Typo');

        $this->actingAs($this->user)
            ->putJson(route('conversations.messages.update', [$this->group, $message]), [
                'body' => 'Fixed typo',
            ])
            ->assertOk()
            ->assertJsonPath('body', 'Fixed typo')
            ->assertJsonPath('edited_at', fn (?string $editedAt) => $editedAt !== null);

        expect($message->fresh()->body)->toBe('Fixed typo')
            ->and($message->fresh()->edited_at)->not->toBeNull();

        Event::assertDispatched(MessageUpdated::class);
        Event::assertDispatchedTimes(ConversationUpdated::class, 1);
        Event::assertDispatched(ConversationUpdated::class, function (ConversationUpdated $event) use ($message) {
            $payload = $event->broadcastWith();

            return broadcastChannelNames($event) === groupParticipantChannels()
                && $payload['kind'] === 'updated'
                && $payload['conversation_id'] === $this->group->id
                && $payload['sender_id'] === $this->user->id
                && $payload['latest_message']['id'] === $message->id
                && $payload['latest_message']['body'] === 'Fixed typo'
                && $payload['latest_message']['edited_at'] !== null
                && $payload['latest_message']['user']['id'] === $this->user->id;
        });
    });
});

describe('destroy', function () {
    test('can delete a message and its stored attachments', function (string $actor) {
        Event::fake([MessageDeleted::class]);
        Storage::fake('local');

        $messageId = uploadMessage($this->colleague, [UploadedFile::fake()->create('draft.pdf', 10, 'application/pdf')])
            ->json('id');

        $path = Attachment::query()->where('attachable_id', $messageId)->value('path');
        Storage::disk('local')->assertExists($path);

        $this->actingAs($this->{$actor})
            ->deleteJson(route('conversations.messages.destroy', [$this->group, $messageId]))
            ->assertNoContent();

        $this->assertSoftDeleted('messages', ['id' => $messageId]);
        Event::assertDispatched(MessageDeleted::class);
        Storage::disk('local')->assertMissing($path);
        expect(Attachment::query()->where('attachable_id', $messageId)->exists())->toBeFalse();
    })->with([
        'the author' => ['colleague'],
        'a conversation admin' => ['user'],
    ]);

    test('direct conversations have no admin: the initiator cannot delete the other person\'s message', function () {
        $direct = $this->chat->findOrCreateDirect($this->user, $this->colleague);
        $message = chatMessage($direct->id, $this->colleague, 'Mine only');

        expect($direct->participants()->pluck('role')->unique()->values()->all())->toBe(['member']);

        $this->actingAs($this->user)
            ->deleteJson(route('conversations.messages.destroy', [$direct, $message]))
            ->assertForbidden();

        expect($message->fresh()->trashed())->toBeFalse();

        $this->actingAs($this->colleague)
            ->deleteJson(route('conversations.messages.destroy', [$direct, $message]))
            ->assertNoContent();
    });
});

describe('reactions', function () {
    test('toggles reactions on and off and returns them grouped in the order first added', function () {
        Event::fake([ReactionToggled::class]);
        $message = chatMessage($this->group->id, $this->colleague, 'Ship it');
        $react = fn (User $actor, string $emoji) => $this->actingAs($actor)
            ->postJson(route('conversations.messages.react', [$this->group, $message]), ['emoji' => $emoji])
            ->assertOk();

        $react($this->user, '👍')
            ->assertJsonCount(1, 'reactions')
            ->assertJsonPath('reactions.0.emoji', '👍')
            ->assertJsonPath('reactions.0.count', 1)
            ->assertJsonPath('reactions.0.users.0.id', $this->user->id);

        $react($this->member, '👍')
            ->assertJsonPath('reactions.0.count', 2)
            ->assertJsonCount(2, 'reactions.0.users');

        $react($this->member, '🎉')
            ->assertJsonCount(2, 'reactions')
            ->assertJsonPath('reactions.0.emoji', '👍')
            ->assertJsonPath('reactions.1.emoji', '🎉');

        // Both groups are now tied at one reaction each, so only first-added order puts 👍 first.
        $reactions = collect($react($this->user, '👍')
            ->assertJsonCount(2, 'reactions')
            ->assertJsonPath('reactions.0.emoji', '👍')
            ->assertJsonPath('reactions.1.emoji', '🎉')
            ->json('reactions'))
            ->keyBy('emoji');

        expect($reactions['👍']['count'])->toBe(1)
            ->and(collect($reactions['👍']['users'])->pluck('id')->all())->toBe([$this->member->id])
            ->and($reactions['🎉']['count'])->toBe(1)
            ->and($message->reactions()->count())->toBe(2);

        Event::assertDispatchedTimes(ReactionToggled::class, 4);
    });
});

describe('typing', function () {
    test('participants can broadcast typing indicators', function () {
        Event::fake([UserTyping::class]);

        $this->actingAs($this->user)
            ->postJson(route('conversations.typing', $this->group), ['is_typing' => true])
            ->assertNoContent();

        Event::assertDispatched(UserTyping::class);
    });
});

describe('guards', function () {
    test('non participants are forbidden', function (Closure $request) {
        Storage::fake('local');
        Event::fake([UserTyping::class]);
        $message = chatMessage($this->group->id, $this->colleague, 'Ship it');

        $request->call($this, $message)->assertForbidden();

        expect(Message::where('body', 'Let me in')->exists())->toBeFalse()
            ->and($message->reactions()->count())->toBe(0);
        Event::assertNotDispatched(UserTyping::class);
    })->with([
        'listing messages' => [fn () => $this->actingAs($this->outsider)
            ->getJson(route('conversations.messages.index', $this->group))],
        'sending a message' => [fn () => sendMessage($this->outsider, ['body' => 'Let me in'])],
        'reacting' => [fn (Message $message) => $this->actingAs($this->outsider)
            ->postJson(route('conversations.messages.react', [$this->group, $message]), ['emoji' => '👍'])],
        'typing' => [fn () => $this->actingAs($this->outsider)
            ->postJson(route('conversations.typing', $this->group), ['is_typing' => true])],
        'downloading an attachment' => [function () {
            $attachmentId = uploadMessage($this->colleague, [UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')])
                ->json('attachments.0.id');

            $this->actingAs($this->user)->get(route('attachments.show', $attachmentId))->assertOk();

            return $this->actingAs($this->outsider)->get(route('attachments.show', $attachmentId));
        }],
    ]);

    test('participants cannot act on messages beyond their role', function (string $actor, string $action, string $target) {
        $message = $target === 'system'
            ? $this->group->messages()->where('type', 'system')->firstOrFail()
            : chatMessage($this->group->id, $this->colleague, 'Original');
        $originalBody = $message->body;
        $parameters = [$this->group, $message];

        $this->actingAs($this->{$actor});

        $response = match ($action) {
            'edit' => $this->putJson(route('conversations.messages.update', $parameters), ['body' => 'Hijacked']),
            'delete' => $this->deleteJson(route('conversations.messages.destroy', $parameters)),
            'react' => $this->postJson(route('conversations.messages.react', $parameters), ['emoji' => '👍']),
        };

        $response->assertForbidden();

        $fresh = $message->fresh();

        expect($fresh->body)->toBe($originalBody)
            ->and($fresh->edited_at)->toBeNull()
            ->and($fresh->trashed())->toBeFalse()
            ->and($fresh->reactions()->count())->toBe(0);
    })->with([
        // Even the conversation admin cannot edit somebody else's message.
        'admin edits a member message' => ['user', 'edit', 'colleague message'],
        'admin edits a system message' => ['user', 'edit', 'system'],
        'member deletes someone else\'s message' => ['member', 'delete', 'colleague message'],
        'admin deletes a system message' => ['user', 'delete', 'system'],
        'admin reacts to a system message' => ['user', 'react', 'system'],
    ]);

    test('rejects invalid input', function (Closure $request, string $field) {
        Storage::fake('local');

        $request->call($this)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    })->with([
        'empty message without attachments' => [fn () => sendMessage($this->user, ['body' => '   ']), 'body'],
        'reply to a message from another conversation' => [function () {
            $direct = $this->chat->findOrCreateDirect($this->user, $this->colleague);
            $foreign = chatMessage($direct->id, $this->colleague, 'Private');

            return sendMessage($this->user, ['body' => 'Leaking reply', 'parent_id' => $foreign->id]);
        }, 'parent_id'],
        'reply to a deleted message' => [function () {
            $parent = chatMessage($this->group->id, $this->colleague, 'Gone');
            $parent->delete();

            return sendMessage($this->user, ['body' => 'Reply', 'parent_id' => $parent->id]);
        }, 'parent_id'],
        'attachment larger than 50 MB' => [fn () => uploadMessage($this->user, [UploadedFile::fake()->create('huge.pdf', 51201, 'application/pdf')]), 'attachments.0'],
        'edit without a body' => [fn () => $this->actingAs($this->user)->putJson(
            route('conversations.messages.update', [$this->group, chatMessage($this->group->id, $this->user, 'Original')]),
            ['body' => ''],
        ), 'body'],
        'reaction without an emoji' => [fn () => $this->actingAs($this->user)->postJson(
            route('conversations.messages.react', [$this->group, chatMessage($this->group->id, $this->colleague, 'Ship it')]),
            [],
        ), 'emoji'],
    ]);

    test('returns not found for messages outside the route scope', function (Closure $request) {
        $request->call($this)->assertNotFound();
    })->with([
        'editing through another conversation' => [function () {
            $direct = $this->chat->findOrCreateDirect($this->user, $this->colleague);
            $message = chatMessage($this->group->id, $this->user, 'Original');

            return $this->actingAs($this->user)
                ->putJson(route('conversations.messages.update', [$direct, $message]), ['body' => 'Scoped?']);
        }],
        'deleting an already deleted message' => [function () {
            $message = chatMessage($this->group->id, $this->colleague, 'Twice');
            $message->delete();

            return $this->actingAs($this->colleague)
                ->deleteJson(route('conversations.messages.destroy', [$this->group, $message]));
        }],
    ]);
});

describe('broadcasting', function () {
    test('deleting the latest message updates the sidebar preview of every participant', function () {
        Event::fake([ConversationUpdated::class]);
        chatMessage($this->group->id, $this->colleague, 'Earlier');
        $message = chatMessage($this->group->id, $this->user, 'Oops');

        $this->actingAs($this->user)
            ->deleteJson(route('conversations.messages.destroy', [$this->group, $message]))
            ->assertNoContent();

        Event::assertDispatchedTimes(ConversationUpdated::class, 1);
        Event::assertDispatched(ConversationUpdated::class, function (ConversationUpdated $event) use ($message) {
            $payload = $event->broadcastWith();

            return count($event->broadcastOn()) === 3
                && $payload['kind'] === 'deleted'
                && $payload['conversation_id'] === $this->group->id
                && $payload['sender_id'] === $this->user->id
                && $payload['latest_message']['id'] === $message->id
                && $payload['latest_message']['body'] === ''
                && $payload['latest_message']['deleted_at'] !== null
                && $payload['latest_message']['attachments'] === [];
        });
    });

    test('changing an older message does not touch the sidebar preview', function (string $action) {
        Event::fake([ConversationUpdated::class]);
        $message = chatMessage($this->group->id, $this->user, 'Old');
        chatMessage($this->group->id, $this->colleague, 'Newer');

        $this->actingAs($this->user);

        match ($action) {
            'edit' => $this->putJson(route('conversations.messages.update', [$this->group, $message]), ['body' => 'Old, fixed'])->assertOk(),
            'delete' => $this->deleteJson(route('conversations.messages.destroy', [$this->group, $message]))->assertNoContent(),
        };

        Event::assertNotDispatched(ConversationUpdated::class);
    })->with(['edit', 'delete']);

    test('sending, editing and deleting the latest message broadcast without errors on the real pipeline', function () {
        $messageId = sendMessage($this->user, ['body' => 'Real broadcast'])->assertCreated()->json('id');

        expect(Message::where('body', 'Real broadcast')->exists())->toBeTrue();

        $this->actingAs($this->user)
            ->putJson(route('conversations.messages.update', [$this->group, $messageId]), ['body' => 'Real, edited'])
            ->assertOk();

        $this->actingAs($this->user)
            ->deleteJson(route('conversations.messages.destroy', [$this->group, $messageId]))
            ->assertNoContent();

        expect(Message::withTrashed()->find($messageId)->trashed())->toBeTrue();
    });
});
