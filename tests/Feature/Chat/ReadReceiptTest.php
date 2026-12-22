<?php

use App\Events\ConversationRead;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->user = User::factory()->create(['team_id' => $this->team->id]);
    TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $this->user->id]);

    $this->colleague = User::factory()->create(['team_id' => $this->team->id]);
    TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $this->colleague->id]);

    $this->otherTeam = Team::factory()->create();
    $this->outsider = User::factory()->create(['team_id' => $this->otherTeam->id]);
    TeamMembership::create(['team_id' => $this->otherTeam->id, 'user_id' => $this->outsider->id]);

    $this->chat = app(ChatService::class);
    $this->group = $this->chat->createConversation([
        'type' => 'group',
        'name' => 'Launch squad',
        'user_ids' => [$this->colleague->id],
    ], $this->user);
});

function readMessage(int $conversationId, User $author, string $body): Message
{
    return Message::create([
        'conversation_id' => $conversationId,
        'user_id' => $author->id,
        'body' => $body,
    ]);
}

/**
 * @param  array<string, mixed>  $payload
 * @param  array<string, string>  $headers
 */
function postRead(User $reader, array $payload, array $headers = [], ?Conversation $conversation = null): TestResponse
{
    return test()->actingAs($reader)
        ->postJson(route('conversations.read', $conversation ?? test()->group), $payload, $headers);
}

function readMarker(User $user): ?int
{
    return ConversationParticipant::query()
        ->where('conversation_id', test()->group->id)
        ->where('user_id', $user->id)
        ->value('last_read_message_id');
}

/**
 * A group of $size participants created by $creator, the colleague among them.
 */
function readGroup(User $creator, int $size): Conversation
{
    $others = User::factory()->count($size - 2)->create(['team_id' => test()->team->id]);

    return test()->chat->createConversation([
        'type' => 'group',
        'name' => 'Crowd',
        'user_ids' => [test()->colleague->id, ...$others->pluck('id')->all()],
    ], $creator);
}

function readChannel(User $creator, bool $private): Conversation
{
    return test()->chat->createConversation([
        'type' => 'channel',
        'name' => $private ? 'Secret' : 'Random',
        'team_id' => test()->team->id,
        'is_private' => $private,
        'user_ids' => [test()->colleague->id],
    ], $creator);
}

describe('marker', function () {
    test('moves up to the displayed message and never back', function () {
        $earlier = readMessage($this->group->id, $this->user, 'Earlier');
        $displayed = readMessage($this->group->id, $this->user, 'On screen');
        readMessage($this->group->id, $this->user, 'Arrived off-screen');

        postRead($this->colleague, ['message_id' => $displayed->id])->assertNoContent();
        postRead($this->colleague, ['message_id' => $earlier->id])->assertNoContent();

        expect(readMarker($this->colleague))->toBe($displayed->id);
    });

    test('accepts a deleted message, still shown as a placeholder', function () {
        $deleted = readMessage($this->group->id, $this->user, 'Oops');
        $deleted->delete();

        postRead($this->colleague, ['message_id' => $deleted->id])->assertNoContent();

        expect(readMarker($this->colleague))->toBe($deleted->id);
    });

    test('rejects a message from another conversation', function () {
        $other = $this->chat->createConversation([
            'type' => 'group',
            'name' => 'Elsewhere',
            'user_ids' => [$this->colleague->id],
        ], $this->user);
        $elsewhere = readMessage($other->id, $this->user, 'Elsewhere');

        postRead($this->colleague, ['message_id' => $elsewhere->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message_id');

        expect(readMarker($this->colleague))->toBeNull();
    });

    test('is forbidden to non participants, who get nothing broadcast', function () {
        Event::fake([ConversationRead::class]);
        $message = readMessage($this->group->id, $this->user, 'Private');

        postRead($this->outsider, ['message_id' => $message->id])->assertForbidden();

        expect(readMarker($this->outsider))->toBeNull();
        Event::assertNotDispatched(ConversationRead::class);
    });
});

describe('broadcast', function () {
    test('is sent once the marker moved, skipping the reading tab', function () {
        Event::fake([ConversationRead::class]);
        $earlier = readMessage($this->group->id, $this->user, 'Earlier');
        $latest = readMessage($this->group->id, $this->user, 'Latest');

        foreach ([$latest, $latest, $earlier] as $message) {
            postRead($this->colleague, ['message_id' => $message->id], ['X-Socket-ID' => '1234.5678'])->assertNoContent();
        }

        Event::assertDispatchedTimes(ConversationRead::class, 1);
        Event::assertDispatched(ConversationRead::class, fn (ConversationRead $event) => $event->socket === '1234.5678'
            && $event->broadcastAs() === 'conversation.read'
            && $event->broadcastWith() === [
                'conversation_id' => $this->group->id,
                'user_id' => $this->colleague->id,
                'user_name' => $this->colleague->name,
                'last_read_message_id' => $latest->id,
            ]);
    });

    test('reaches the reader, the conversation when it shows receipts and the peer of a direct message', function (Closure $conversation, bool $receipts, bool $direct) {
        Event::fake([ConversationRead::class]);
        $conversation = $conversation->call($this);
        $message = readMessage($conversation->id, $this->user, 'Read me');

        postRead($this->colleague, ['message_id' => $message->id], [], $conversation)->assertNoContent();

        $expected = [
            'private-user.'.$this->colleague->id,
            ...($receipts ? ['private-conversation.'.$conversation->id] : []),
            ...($direct ? ['private-user.'.$this->user->id] : []),
        ];
        Event::assertDispatched(ConversationRead::class, fn (ConversationRead $event) => array_map(fn (PrivateChannel $channel) => $channel->name, $event->broadcastOn()) === $expected);
    })->with([
        'direct message' => [fn () => $this->chat->findOrCreateDirect($this->user, $this->colleague), true, true],
        'group at the cap' => [fn () => readGroup($this->user, Conversation::READ_RECEIPTS_MAX_PARTICIPANTS), true, false],
        'group above the cap' => [fn () => readGroup($this->user, Conversation::READ_RECEIPTS_MAX_PARTICIPANTS + 1), false, false],
        'public channel' => [fn () => readChannel($this->user, private: false), false, false],
        'private channel' => [fn () => readChannel($this->user, private: true), false, false],
    ]);

    test('a failure is reported without failing the saved read', function () {
        Exceptions::fake();
        Broadcast::extend('failing', fn () => new class extends NullBroadcaster
        {
            public function broadcast(array $channels, $event, array $payload = [])
            {
                throw new BroadcastException('Reverb is unreachable.');
            }
        });
        config([
            'broadcasting.connections.failing' => ['driver' => 'failing'],
            'broadcasting.default' => 'failing',
        ]);
        $message = readMessage($this->group->id, $this->user, 'Read me');

        postRead($this->colleague, ['message_id' => $message->id])->assertNoContent();

        expect(readMarker($this->colleague))->toBe($message->id);
        Exceptions::assertReported(BroadcastException::class);
    });
});

describe('initial state', function () {
    test('lists who read what, without the viewer nor those who never read', function () {
        $silent = User::factory()->create(['team_id' => $this->team->id]);
        $this->chat->addParticipants($this->group, [$silent->id], $this->user);
        $first = readMessage($this->group->id, $this->user, 'First');
        $second = readMessage($this->group->id, $this->colleague, 'Second');
        $this->chat->markAsRead($this->group, $this->colleague, $first->id);
        $this->chat->markAsRead($this->group, $this->user, $second->id);

        $this->actingAs($this->user)
            ->get(route('chat.show', $this->group))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('conversation.last_read_message_id', $second->id)
                ->where('conversation.read_markers', [[
                    'user_id' => $this->colleague->id,
                    'name' => $this->colleague->name,
                    'last_read_message_id' => $first->id,
                ]])
            );
    });

    test('is left out where read receipts are off', function (Closure $conversation) {
        $conversation = $conversation->call($this);
        $message = readMessage($conversation->id, $this->user, 'Unseen');
        $this->chat->markAsRead($conversation, $this->colleague, $message->id);

        $this->actingAs($this->user)
            ->get(route('chat.show', $conversation))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('conversation.id', $conversation->id)
                ->missing('conversation.read_markers')
            );
    })->with([
        'channel' => fn () => readChannel($this->user, private: false),
        'group above the cap' => fn () => readGroup($this->user, Conversation::READ_RECEIPTS_MAX_PARTICIPANTS + 1),
    ]);
});

describe('sidebar seen', function () {
    test('a direct message row carries how far the peer read', function () {
        $direct = $this->chat->findOrCreateDirect($this->user, $this->colleague);
        $message = readMessage($direct->id, $this->user, 'Seen?');
        $this->chat->markAsRead($direct, $this->user, $message->id);

        $this->actingAs($this->user)
            ->getJson(route('conversations.show', $direct))
            ->assertJsonPath('peer_last_read_message_id', null);

        $this->chat->markAsRead($direct, $this->colleague, $message->id);

        $this->getJson(route('conversations.direct'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $direct->id)
            ->assertJsonPath('data.0.peer_last_read_message_id', $message->id);
    });

    test('is left out of group and channel rows', function () {
        $channel = readChannel($this->user, private: false);
        $this->chat->markAsRead($this->group, $this->colleague, readMessage($this->group->id, $this->user, 'Group')->id);
        $this->chat->markAsRead($channel, $this->colleague, readMessage($channel->id, $this->user, 'Channel')->id);

        $this->actingAs($this->user)
            ->getJson(route('conversations.direct'))
            ->assertJsonPath('data.0.id', $this->group->id)
            ->assertJsonMissingPath('data.0.peer_last_read_message_id');

        $this->getJson(route('conversations.channels'))
            ->assertJsonPath('0.channels.0.id', $channel->id)
            ->assertJsonMissingPath('0.channels.0.peer_last_read_message_id');
    });
});
