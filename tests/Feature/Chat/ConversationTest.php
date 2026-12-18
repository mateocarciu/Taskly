<?php

use App\Events\ConversationParticipantRemoved;
use App\Events\ConversationUpdated;
use App\Events\MessageSent;
use App\Models\Attachment;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\ChatService;
use App\Services\TeamService;
use App\Services\UserService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->user = conversationTeamMember($this->team);
    $this->colleague = conversationTeamMember($this->team);

    $this->otherTeam = Team::factory()->create();
    $this->outsider = conversationTeamMember($this->otherTeam);

    $this->chat = app(ChatService::class);
    $this->group = $this->chat->createConversation([
        'type' => 'group',
        'name' => 'Launch squad',
        'user_ids' => [$this->colleague->id],
    ], $this->user);
});

test('non participants are forbidden', function (string $method, string $route, array $payload) {
    $this->actingAs($this->outsider)
        ->{$method}(route($route, $this->group), $payload)
        ->assertForbidden();
})->with([
    'show' => ['get', 'chat.show', []],
    'add participants' => ['postJson', 'conversations.participants.store', fn () => ['user_ids' => [$this->colleague->id]]],
    'leave' => ['delete', 'conversations.leave', []],
    'mark as read' => ['postJson', 'conversations.read', fn () => ['message_id' => conversationMessage($this->group, $this->colleague, 'Hi')->id]],
    'list members' => ['getJson', 'conversations.participants.index', []],
    'sidebar row' => ['getJson', 'conversations.show', []],
    'mute' => ['putJson', 'conversations.mute', ['muted' => true]],
]);

describe('index', function () {
    test('renders without the sidebar lists, which load from their own endpoints', function () {
        $this->actingAs($this->user)
            ->get(route('chat.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Chat/Index')
                ->missing('directMessages')
                ->missing('channelGroups')
            );
    });
});

describe('sidebar', function () {
    test('lists the direct messages and groups of the user only, and the channels by team', function () {
        $direct = $this->chat->findOrCreateDirect($this->user, $this->colleague);
        conversationChannel($this->team, 'Random', $this->user);
        conversationMessage($direct, $this->colleague, 'Latest');

        $this->actingAs($this->user)
            ->getJson(route('conversations.direct'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $direct->id)
            ->assertJsonPath('data.1.id', $this->group->id)
            ->assertJsonPath('data.1.name', 'Launch squad')
            ->assertJsonPath('pagination.has_more', false);

        $this->getJson(route('conversations.channels'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.team.id', $this->team->id)
            ->assertJsonCount(1, '0.channels')
            ->assertJsonPath('0.channels.0.name', 'random');

        $this->actingAs($this->outsider)
            ->getJson(route('conversations.direct'))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    });

    test('pages through the direct messages by latest activity without repeating any', function () {
        $expected = User::factory()
            ->count(ChatService::CONVERSATIONS_PER_PAGE + 4)
            ->create()
            ->map(function (User $other, int $index): int {
                $this->travelTo(now()->subHours($index + 1));
                $conversation = $this->chat->findOrCreateDirect($this->user, $other);
                $this->travelBack();

                return $conversation->id;
            })
            ->prepend($this->group->id)
            ->all();

        $first = $this->actingAs($this->user)
            ->getJson(route('conversations.direct'))
            ->assertOk()
            ->assertJsonCount(ChatService::CONVERSATIONS_PER_PAGE, 'data')
            ->assertJsonPath('pagination.has_more', true)
            ->json();

        $second = $this->getJson(route('conversations.direct', ['cursor' => $first['pagination']['next_cursor']]))
            ->assertOk()
            ->assertJsonPath('pagination.has_more', false)
            ->json();

        expect(collect([...$first['data'], ...$second['data']])->pluck('id')->all())->toBe($expected);
    });

    test('searches group names and the other participants, literally', function () {
        $this->user->update(['name' => 'Zebulon Owner']);
        $ada = User::factory()->create(['name' => 'Ada Lovelace']);
        $grace = User::factory()->create(['name' => 'Grace 100% Hopper']);
        $withAda = $this->chat->findOrCreateDirect($this->user, $ada);
        $withGrace = $this->chat->findOrCreateDirect($this->user, $grace);

        $search = fn (string $term): array => collect($this->actingAs($this->user)
            ->getJson(route('conversations.direct', ['search' => $term]))
            ->assertOk()
            ->json('data'))->pluck('id')->all();

        expect($search('lovelace'))->toBe([$withAda->id])
            ->and($search('squad'))->toBe([$this->group->id])
            ->and($search('100%'))->toBe([$withGrace->id])
            ->and($search('%'))->toBe([$withGrace->id])
            ->and($search('Zebulon'))->toBe([]);

        $this->getJson(route('conversations.direct', ['search' => str_repeat('a', 256)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('search');
    });

    test('returns one conversation as a sidebar row', function () {
        conversationMessage($this->group, $this->user, 'Ping');

        $this->actingAs($this->colleague)
            ->getJson(route('conversations.show', $this->group))
            ->assertOk()
            ->assertJsonPath('id', $this->group->id)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('latest_message.body', 'Ping')
            ->assertJsonPath('participant_count', 2);
    });

    test('member changes reach the sidebars of every member, new ones included', function () {
        Event::fake([MessageSent::class, ConversationUpdated::class]);
        $newcomer = conversationTeamMember($this->team);

        $created = $this->chat->createConversation([
            'type' => 'group',
            'name' => 'Fresh',
            'user_ids' => [$this->colleague->id],
        ], $this->user);
        $this->chat->addParticipants($created, [$newcomer->id], $this->user);
        $this->chat->leaveConversation($created, $this->colleague);

        $recipients = Event::dispatched(ConversationUpdated::class)
            ->map(fn (array $arguments) => $arguments[0])
            ->filter(fn (ConversationUpdated $event) => $event->conversationId === $created->id)
            ->map(fn (ConversationUpdated $event) => collect($event->recipientIds)->sort()->values()->all())
            ->values()
            ->all();

        expect($recipients)->toBe([
            collect([$this->user->id, $this->colleague->id])->sort()->values()->all(),
            collect([$this->user->id, $this->colleague->id, $newcomer->id])->sort()->values()->all(),
            collect([$this->user->id, $newcomer->id])->sort()->values()->all(),
        ]);
    });

    test('a new message moves the conversation activity forward, never back', function () {
        $this->travelTo(now()->addHour());
        $latest = conversationMessage($this->group, $this->colleague, 'Later');
        $this->travelBack();

        $this->travelTo(now()->subDay());
        conversationMessage($this->group, $this->colleague, 'Backdated');
        $this->travelBack();

        expect($this->group->fresh()->last_activity_at->equalTo($latest->created_at))->toBeTrue();
    });

    test('totals the unread direct messages and groups, muted conversations, channels and read ones aside', function () {
        $direct = $this->chat->findOrCreateDirect($this->user, $this->colleague);
        $read = conversationMessage($direct, $this->colleague, 'Read');
        $this->chat->markAsRead($direct, $this->user, $read->id);
        conversationMessage($direct, $this->colleague, 'Unread');
        conversationMessage($direct, $this->user, 'Own');
        conversationMessage($direct, $this->colleague, 'Deleted')->delete();
        conversationMessage($this->group, $this->colleague, 'Group', ['type' => 'system']);
        conversationMessage($this->group, $this->colleague, 'Group');
        conversationMessage($this->group, $this->colleague, 'Group again');

        $muted = $this->chat->findOrCreateDirect($this->user, conversationTeamMember($this->team));
        conversationMessage($muted, $muted->users()->whereKeyNot($this->user->id)->first(), 'Muted');
        $this->chat->setMuted($muted, $this->user, true);

        $channel = conversationChannel($this->team, 'Random', $this->user);
        conversationMessage($channel, $this->colleague, 'Channel');

        $this->actingAs($this->user)
            ->getJson(route('conversations.direct.unread'))
            ->assertOk()
            ->assertExactJson(['unread_total' => 3]);

        $this->actingAs($this->colleague)
            ->getJson(route('conversations.direct.unread'))
            ->assertOk()
            ->assertExactJson(['unread_total' => 1]);
    });

    test('the unread total requires authentication', function () {
        $this->getJson(route('conversations.direct.unread'))->assertUnauthorized();
    });
});

describe('participant preview', function () {
    test('lists a few participants by name with the count and the user role, never the whole list', function () {
        $members = collect(range(1, 6))->map(fn (int $index) => conversationTeamMember($this->team, ['name' => "Member {$index}"]));
        $big = $this->chat->createConversation([
            'type' => 'group',
            'user_ids' => $members->pluck('id')->all(),
        ], $this->colleague);

        $conversations = collect($this->actingAs($this->user)
            ->getJson(route('conversations.direct'))
            ->json('data'));

        expect($conversations->contains(fn (array $conversation) => $conversation['id'] === $this->group->id
            && $conversation['participant_count'] === 2
            && $conversation['role'] === 'admin'
            && ! array_key_exists('participants', $conversation)))->toBeTrue();

        $this->actingAs($members->first())
            ->get(route('chat.show', $big))
            ->assertInertia(fn (Assert $page) => $page
                ->where('conversation.participant_count', 7)
                ->where('conversation.role', 'member')
                ->where('conversation.participant_preview', fn ($preview) => collect($preview)->pluck('name')->all()
                    === $members->push($this->colleague)->pluck('name')->sort()->take(Conversation::PARTICIPANT_PREVIEW_SIZE)->values()->all()));
    });
});

describe('members', function () {
    test('lists the members admins first, then by name, one page at a time', function () {
        $members = User::factory()
            ->count(ChatService::PARTICIPANTS_PER_PAGE)
            ->sequence(fn ($sequence) => ['name' => 'Member '.str_pad((string) $sequence->index, 3, '0', STR_PAD_LEFT)])
            ->create();
        $this->chat->addParticipants($this->group, $members->pluck('id')->all(), $this->user);

        $first = $this->actingAs($this->colleague)
            ->getJson(route('conversations.participants.index', $this->group))
            ->assertOk()
            ->assertJsonCount(ChatService::PARTICIPANTS_PER_PAGE, 'data')
            ->assertJsonPath('data.0', ['id' => $this->user->id, 'name' => $this->user->name, 'role' => 'admin'])
            ->assertJsonPath('pagination.has_more', true)
            ->json();

        $second = $this->getJson(route('conversations.participants.index', [$this->group, 'cursor' => $first['pagination']['next_cursor']]))
            ->assertOk()
            ->assertJsonPath('pagination.has_more', false)
            ->json();

        $ids = collect([...$first['data'], ...$second['data']])->pluck('id');

        expect($ids)->toHaveCount(ChatService::PARTICIPANTS_PER_PAGE + 2)
            ->and($ids->unique())->toHaveCount(ChatService::PARTICIPANTS_PER_PAGE + 2)
            ->and(collect($second['data'])->pluck('role')->unique()->all())->toBe(['member']);
    });
});

describe('users to add', function () {
    test('offers only people who can still join a channel', function () {
        $admin = conversationTeamMember($this->team, ['role' => 'admin']);
        $channel = conversationChannel($this->team, 'Ops', $admin, private: true);
        $teammate = conversationTeamMember($this->team);

        $ids = collect($this->actingAs($admin)
            ->getJson(route('users.index', ['conversation_id' => $channel->id]))
            ->assertOk()
            ->json('data'))->pluck('id');

        expect($ids)->toContain($this->user->id, $this->colleague->id, $teammate->id)
            ->not->toContain($admin->id, $this->outsider->id);
    });

    test('leaves out the participants of a group, whatever their team', function () {
        $ids = collect($this->actingAs($this->user)
            ->getJson(route('users.index', ['conversation_id' => $this->group->id]))
            ->assertOk()
            ->json('data'))->pluck('id');

        expect($ids)->toContain($this->outsider->id)
            ->not->toContain($this->user->id, $this->colleague->id);
    });

    test('forbids listing them for a conversation the user cannot add people to', function () {
        $this->actingAs($this->outsider)
            ->getJson(route('users.index', ['conversation_id' => $this->group->id]))
            ->assertForbidden();
    });
});

describe('show', function () {
    test('renders only the latest page of messages in ascending order', function () {
        $messages = collect(range(1, ChatService::MESSAGES_PER_PAGE + 5))
            ->map(fn (int $i) => conversationMessage($this->group, $this->colleague, "Message {$i}"));

        $expectedIds = $messages->pluck('id')
            ->slice(-ChatService::MESSAGES_PER_PAGE)
            ->values()
            ->all();

        $response = $this->actingAs($this->user)
            ->get(route('chat.show', $this->group))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Chat/Show')
                ->where('conversation.id', $this->group->id)
                ->has('messages', ChatService::MESSAGES_PER_PAGE)
                ->where('pagination.has_more', true)
                ->where('pagination.next_cursor', $expectedIds[0])
                ->missing('directMessages')
                ->missing('channelGroups')
            );

        expect(collect($response->inertiaProps('messages'))->pluck('id')->all())->toBe($expectedIds);
    });

    test('reports no more pages when every message fits on the first page', function () {
        conversationMessage($this->group, $this->colleague, 'Hello');

        $this->actingAs($this->user)
            ->get(route('chat.show', $this->group))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Chat/Show')
                ->has('messages', 2)
                ->where('messages.0.type', 'system')
                ->where('messages.1.body', 'Hello')
                ->where('pagination.has_more', false)
                ->where('pagination.next_cursor', null)
            );
    });

    test('does not mark the conversation as read, and a partial reload only computes what it asks for', function () {
        conversationMessage($this->group, $this->user, 'Ping');

        $this->actingAs($this->colleague)
            ->get(route('chat.show', $this->group))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('messages', fn (Assert $reload) => $reload
                    ->has('messages', 2)
                    ->missing('pagination')
                )
            );

        expect(participantFor($this->group, $this->colleague)->last_read_message_id)->toBeNull();
    });
});

describe('store', function () {
    test('creates a direct conversation once and reuses it whoever starts it', function () {
        $first = $this->actingAs($this->user)
            ->postJson(route('conversations.store'), ['type' => 'direct', 'user_ids' => [$this->colleague->id]])
            ->assertCreated()
            ->assertJsonPath('type', 'direct');

        $second = $this->actingAs($this->user)
            ->postJson(route('conversations.store'), ['type' => 'direct', 'user_ids' => [$this->colleague->id]])
            ->assertCreated();

        expect($second->json('id'))->toBe($first->json('id'))
            ->and(Conversation::where('type', 'direct')->count())->toBe(1);

        $this->actingAs($this->colleague)
            ->post(route('conversations.store'), ['type' => 'direct', 'user_ids' => [$this->user->id]])
            ->assertRedirect(route('chat.show', $first->json('id')));
    });

    test('rejects invalid conversations', function (array $payload, string $errorKey) {
        $count = Conversation::count();

        $this->actingAs($this->user)
            ->postJson(route('conversations.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorKey);

        expect(Conversation::count())->toBe($count);
    })->with([
        'direct with yourself' => [fn () => ['type' => 'direct', 'user_ids' => [$this->user->id]], 'user_ids.0'],
        'direct with more than one colleague' => [fn () => ['type' => 'direct', 'user_ids' => [$this->colleague->id, $this->outsider->id]], 'user_ids'],
        'group without a name' => [fn () => ['type' => 'group', 'user_ids' => [$this->colleague->id]], 'name'],
    ]);

    test('only owners and admins create channels', function (string $role, int $status) {
        $creator = conversationTeamMember($this->team, ['role' => $role]);

        $this->actingAs($creator)
            ->postJson(route('conversations.store'), [
                'type' => 'channel',
                'name' => 'ideas',
                'team_id' => $this->team->id,
                'is_private' => true,
                'user_ids' => [$this->colleague->id],
            ])
            ->assertStatus($status);
    })->with([
        'owner' => ['owner', 201],
        'admin' => ['admin', 201],
        'member' => ['member', 403],
    ]);

    test('rejects private channel members from outside its team', function () {
        $count = Conversation::count();

        $this->actingAs(conversationTeamMember($this->team, ['role' => 'admin']))
            ->postJson(route('conversations.store'), [
                'type' => 'channel',
                'name' => 'leads',
                'team_id' => $this->team->id,
                'is_private' => true,
                'user_ids' => [$this->colleague->id, $this->outsider->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_ids');

        expect(Conversation::count())->toBe($count);
    });

    test('creates a group conversation with members from any team', function () {
        $response = $this->actingAs($this->user)
            ->postJson(route('conversations.store'), [
                'type' => 'group',
                'name' => 'Design review',
                'user_ids' => [$this->colleague->id, $this->outsider->id],
            ])
            ->assertCreated()
            ->assertJsonPath('type', 'group')
            ->assertJsonPath('name', 'Design review');

        $conversation = Conversation::findOrFail($response->json('id'));

        expect($conversation->participants()->pluck('user_id')->sort()->values()->all())
            ->toBe(collect([$this->user->id, $this->colleague->id, $this->outsider->id])->sort()->values()->all())
            ->and(participantFor($conversation, $this->user)->role)->toBe('admin')
            ->and(participantFor($conversation, $this->colleague)->role)->toBe('member')
            ->and($conversation->messages()->where('type', 'system')->count())->toBe(1);

        $this->actingAs($this->user)
            ->post(route('conversations.store'), [
                'type' => 'group',
                'name' => 'Ops',
                'user_ids' => [$this->colleague->id],
            ])
            ->assertRedirect(route('chat.show', Conversation::where('name', 'Ops')->firstOrFail()));
    });

    test('a private channel accepts anyone the user picker offers for its team, admins of other teams included', function () {
        $creator = conversationTeamMember($this->team, ['role' => 'admin']);
        $admin = conversationTeamMember($this->otherTeam, ['role' => 'admin']);

        $offeredIds = collect($this->actingAs($creator)
            ->getJson(route('users.index', ['team_id' => $this->team->id, 'exclude_self' => 1]))
            ->assertOk()
            ->json('data'))->pluck('id');

        expect($offeredIds)->toContain($this->colleague->id, $admin->id)->not->toContain($this->outsider->id);

        $channel = $this->postJson(route('conversations.store'), [
            'type' => 'channel',
            'name' => 'staff',
            'team_id' => $this->team->id,
            'is_private' => true,
            'user_ids' => $offeredIds->all(),
        ])->assertCreated();

        expect(Conversation::findOrFail($channel->json('id'))->participants()->pluck('user_id'))
            ->toContain($creator->id, ...$offeredIds->all());
    });

    test('public channels include every team member, private channels the selected ones and every owner and admin', function () {
        $creator = conversationTeamMember($this->team, ['role' => 'admin']);
        $foreignAdmin = conversationTeamMember($this->otherTeam, ['role' => 'admin']);
        $third = conversationTeamMember($this->team);

        $public = $this->actingAs($creator)
            ->postJson(route('conversations.store'), [
                'type' => 'channel',
                'name' => '#Product Updates',
                'team_id' => $this->team->id,
            ])
            ->assertCreated()
            ->assertJsonPath('name', 'product-updates')
            ->assertJsonPath('team_id', $this->team->id)
            ->assertJsonPath('is_private', false);

        expect(Conversation::findOrFail($public->json('id'))->participants()->pluck('user_id'))
            ->toContain($creator->id, $this->user->id, $this->colleague->id, $foreignAdmin->id)
            ->not->toContain($this->outsider->id);

        $private = $this->actingAs($creator)
            ->postJson(route('conversations.store'), [
                'type' => 'channel',
                'name' => 'leads',
                'team_id' => $this->team->id,
                'is_private' => true,
                'user_ids' => [$this->colleague->id],
            ])
            ->assertCreated();

        $privateChannel = Conversation::findOrFail($private->json('id'));

        expect($privateChannel->participants()->pluck('user_id'))
            ->toHaveCount(3)
            ->toContain($creator->id, $this->colleague->id, $foreignAdmin->id)
            ->not->toContain($third->id)
            ->and(participantFor($privateChannel, $creator)->joined_via_role)->toBeFalse()
            ->and(participantFor($privateChannel, $foreignAdmin)->joined_via_role)->toBeTrue()
            ->and(participantFor($privateChannel, $creator)->role)->toBe('admin')
            ->and(participantFor($privateChannel, $this->colleague)->role)->toBe('member');
    });
});

describe('participants', function () {
    test('group members can add new participants', function () {
        $newcomer = User::factory()->create(['team_id' => $this->team->id]);

        $this->actingAs($this->colleague)
            ->postJson(route('conversations.participants.store', $this->group), ['user_ids' => [$newcomer->id]])
            ->assertOk();

        expect(participantFor($this->group, $newcomer))->not->toBeNull()
            ->and($this->group->messages()->where('type', 'system')->latest('id')->first()->body)
            ->toContain($newcomer->name);
    });

    test('cannot add users from another team to a channel', function () {
        $admin = conversationTeamMember($this->team, ['role' => 'admin']);
        $channel = conversationChannel($this->team, 'ops', $admin, private: true);

        $this->actingAs($admin)
            ->postJson(route('conversations.participants.store', $channel), ['user_ids' => [$this->outsider->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_ids');

        expect(participantFor($channel, $this->outsider))->toBeNull();
    });
});

describe('leave', function () {
    test('a member can leave a group conversation, with no content for json requests', function () {
        $third = User::factory()->create(['team_id' => $this->team->id]);
        $this->chat->addParticipants($this->group, [$third->id], $this->user);

        $this->actingAs($this->colleague)
            ->delete(route('conversations.leave', $this->group))
            ->assertRedirect(route('chat.index'));

        expect(participantFor($this->group, $this->colleague))->toBeNull()
            ->and($this->group->messages()->where('type', 'system')->latest('id')->first()->body)
            ->toBe("{$this->colleague->name} left the conversation.");

        $this->actingAs($third)
            ->deleteJson(route('conversations.leave', $this->group))
            ->assertNoContent();

        expect(participantFor($this->group, $third))->toBeNull();
    });

    test('cannot leave a direct conversation', function () {
        $direct = $this->chat->findOrCreateDirect($this->user, $this->colleague);

        $this->actingAs($this->user)
            ->delete(route('conversations.leave', $direct))
            ->assertForbidden();

        expect(participantFor($direct, $this->user))->not->toBeNull();
    });
});

describe('remove participant', function () {
    test('an admin removes a member, who is told and loses access', function () {
        Event::fake([ConversationParticipantRemoved::class, MessageSent::class, ConversationUpdated::class]);

        $this->actingAs($this->user)
            ->from(route('chat.show', $this->group))
            ->delete(route('conversations.participants.destroy', [$this->group, $this->colleague]))
            ->assertRedirect(route('chat.show', $this->group));

        expect(participantFor($this->group, $this->colleague))->toBeNull()
            ->and($this->group->messages()->where('type', 'system')->latest('id')->first()->body)
            ->toBe("{$this->user->name} removed {$this->colleague->name} from the conversation.");

        Event::assertDispatched(ConversationParticipantRemoved::class, fn (ConversationParticipantRemoved $event) => $event->conversationId === $this->group->id
            && $event->userId === $this->colleague->id);
        Event::assertDispatched(ConversationUpdated::class, fn (ConversationUpdated $event) => $event->recipientIds === [$this->user->id]);

        $this->actingAs($this->colleague)
            ->get(route('chat.show', $this->group))
            ->assertForbidden();
    });

    test('an owner or admin removes a member from a private channel, with no content for json requests', function () {
        $admin = conversationTeamMember($this->team, ['role' => 'admin']);
        $channel = conversationChannel($this->team, 'ops', $admin, private: true);
        $this->chat->addParticipants($channel, [$this->colleague->id], $admin);

        $this->actingAs($admin)
            ->deleteJson(route('conversations.participants.destroy', [$channel, $this->colleague]))
            ->assertNoContent();

        expect(participantFor($channel, $this->colleague))->toBeNull();
    });

    test('only an admin can remove, and only a member other than themselves', function (Closure $setup) {
        [$actor, $conversation, $member] = $setup->call($this);

        $this->actingAs($actor)
            ->delete(route('conversations.participants.destroy', [$conversation, $member]))
            ->assertForbidden();
    })->with([
        'a member removing someone' => [function () {
            $third = conversationTeamMember($this->team);
            $this->chat->addParticipants($this->group, [$third->id], $this->user);

            return [$this->colleague, $this->group, $third];
        }],
        'an admin removing themselves' => [fn () => [$this->user, $this->group, $this->user]],
        'an admin removing another admin' => [function () {
            participantFor($this->group, $this->colleague)->update(['role' => 'admin']);

            return [$this->user, $this->group, $this->colleague];
        }],
        'someone who is not a participant' => [fn () => [$this->user, $this->group, $this->outsider]],
        'a direct conversation' => [fn () => [
            $this->user,
            $this->chat->findOrCreateDirect($this->user, $this->colleague),
            $this->colleague,
        ]],
        'an outsider' => [fn () => [$this->outsider, $this->group, $this->colleague]],
        'a member of a private channel, even its creator' => [function () {
            $channel = conversationChannel($this->team, 'ops', conversationTeamMember($this->team, ['role' => 'admin']), private: true);
            participantFor($channel, $channel->creator)->delete();
            $this->chat->addParticipants($channel, [$this->user->id, $this->colleague->id], User::where('role', 'admin')->first());
            $channel->update(['created_by' => $this->user->id]);

            return [$this->user, $channel, $this->colleague];
        }],
        'an admin removing another admin from a private channel' => [function () {
            $admin = conversationTeamMember($this->team, ['role' => 'admin']);
            $other = conversationTeamMember($this->team, ['role' => 'owner']);

            return [$admin, conversationChannel($this->team, 'ops', $admin, private: true), $other];
        }],
        'an admin removing someone from a public channel' => [function () {
            $admin = conversationTeamMember($this->team, ['role' => 'admin']);

            return [$admin, conversationChannel($this->team, 'news', $admin), $this->colleague];
        }],
    ]);
});

describe('deleted authors', function () {
    test('deleting an account keeps its messages, attachments and quotes, without an author', function () {
        Storage::fake('local');

        $message = $this->chat->sendMessage($this->group, [
            'body' => 'Specs attached',
            'attachments' => [UploadedFile::fake()->create('spec.pdf', 10, 'application/pdf')],
        ], $this->colleague);
        $reply = $this->chat->sendMessage($this->group, ['body' => 'Thanks', 'parent_id' => $message->id], $this->user);
        participantFor($this->group, $this->user)->update(['last_read_message_id' => $message->id - 1]);

        app(UserService::class)->delete($this->colleague);

        expect(Message::find($message->id)?->user_id)->toBeNull()
            ->and(Attachment::query()->where('attachable_id', $message->id)->value('user_id'))->toBeNull();

        $messages = collect($this->actingAs($this->user)
            ->getJson(route('conversations.messages.index', $this->group))
            ->assertOk()
            ->json('data'))->keyBy('id');

        expect($messages[$message->id]['user'])->toBeNull()
            ->and($messages[$message->id]['body'])->toBe('Specs attached')
            ->and($messages[$message->id]['attachments'])->toHaveCount(1)
            ->and($messages[$reply->id]['reply_to']['user'])->toBeNull();

        $this->actingAs($this->user)
            ->getJson(route('conversations.show', $this->group))
            ->assertJsonPath('unread_count', 1);
    });
});

describe('mute', function () {
    test('a participant mutes and unmutes a conversation for themselves only', function () {
        $this->actingAs($this->user)
            ->putJson(route('conversations.mute', $this->group), ['muted' => true])
            ->assertNoContent();

        expect(participantFor($this->group, $this->user)->is_muted)->toBeTrue()
            ->and(participantFor($this->group, $this->colleague)->is_muted)->toBeFalse();

        $this->actingAs($this->user)
            ->getJson(route('conversations.show', $this->group))
            ->assertJsonPath('is_muted', true);

        $this->actingAs($this->user)
            ->putJson(route('conversations.mute', $this->group), ['muted' => false])
            ->assertNoContent();

        expect(participantFor($this->group, $this->user)->is_muted)->toBeFalse();
    });

    test('requires a boolean', function () {
        $this->actingAs($this->user)
            ->putJson(route('conversations.mute', $this->group), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('muted');
    });
});

describe('channel rules', function () {
    test('owners and admins manage private channels, members cannot', function () {
        $admin = conversationTeamMember($this->team, ['role' => 'admin']);
        $channel = conversationChannel($this->team, 'ops', $admin, private: true);
        $this->chat->addParticipants($channel, [$this->user->id], $admin);

        $this->actingAs($this->user)
            ->postJson(route('conversations.participants.store', $channel), ['user_ids' => [$this->colleague->id]])
            ->assertForbidden();

        $this->actingAs($admin)
            ->postJson(route('conversations.participants.store', $channel), ['user_ids' => [$this->colleague->id]])
            ->assertOk();

        expect(participantFor($channel, $this->colleague))->not->toBeNull();
    });

    test('nobody adds members to a public channel, whose members are its team', function () {
        $admin = conversationTeamMember($this->team, ['role' => 'admin']);
        $channel = conversationChannel($this->team, 'news', $admin);

        $this->actingAs($admin)
            ->postJson(route('conversations.participants.store', $channel), ['user_ids' => [$this->outsider->id]])
            ->assertForbidden();
    });

    test('only members leave a private channel; nobody leaves a public one', function (Closure $setup, int $status) {
        [$actor, $channel] = $setup->call($this);

        $this->actingAs($actor)
            ->deleteJson(route('conversations.leave', $channel))
            ->assertStatus($status);
    })->with([
        'a member of a private channel' => [function () {
            $admin = conversationTeamMember($this->team, ['role' => 'admin']);
            $channel = conversationChannel($this->team, 'ops', $admin, private: true);
            $this->chat->addParticipants($channel, [$this->user->id], $admin);

            return [$this->user, $channel];
        }, 204],
        'an admin of a private channel' => [function () {
            $admin = conversationTeamMember($this->team, ['role' => 'admin']);

            return [$admin, conversationChannel($this->team, 'ops', $admin, private: true)];
        }, 403],
        'a member of a public channel' => [fn () => [
            $this->user,
            conversationChannel($this->team, 'news', conversationTeamMember($this->team, ['role' => 'admin'])),
        ], 403],
    ]);

    test('owners and admins moderate every channel, whatever its creator', function () {
        $admin = conversationTeamMember($this->team, ['role' => 'admin']);
        $creator = conversationTeamMember($this->team, ['role' => 'owner']);
        $channel = conversationChannel($this->team, 'news', $creator);
        $message = conversationMessage($channel, $this->colleague, 'Spam');

        $this->actingAs($this->user)
            ->deleteJson(route('conversations.messages.destroy', [$channel, $message]))
            ->assertForbidden();

        $this->actingAs($admin)
            ->deleteJson(route('conversations.messages.destroy', [$channel, $message]))
            ->assertSuccessful();
    });

    test('a promoted user joins every channel, and leaves the private ones they only saw as admin once demoted', function () {
        $admin = conversationTeamMember($this->team, ['role' => 'admin']);
        $public = conversationChannel($this->team, 'news', $admin);
        $hidden = conversationChannel($this->team, 'leads', $admin, private: true);
        $invited = conversationChannel($this->team, 'ops', $admin, private: true);
        $foreign = conversationChannel($this->otherTeam, 'foreign', $admin, private: true);
        $this->chat->addParticipants($invited, [$this->user->id], $admin);

        app(TeamService::class)->promoteToAdmin($this->user);

        foreach ([$public, $hidden, $invited, $foreign] as $channel) {
            expect(participantFor($channel, $this->user)?->role)->toBe('admin');
        }

        app(TeamService::class)->demoteToMember($this->user);

        expect(participantFor($public, $this->user)?->role)->toBe('member')
            ->and(participantFor($invited, $this->user)?->role)->toBe('member')
            ->and(participantFor($hidden, $this->user))->toBeNull()
            ->and(participantFor($foreign, $this->user))->toBeNull();
    });

    test('a new admin and a new owner join every channel', function () {
        $admin = conversationTeamMember($this->team, ['role' => 'admin']);
        $hidden = conversationChannel($this->team, 'leads', $admin, private: true);
        $owner = User::factory()->create(['role' => 'owner']);

        $created = app(UserService::class)->create([
            'name' => 'Ada',
            'email' => 'ada@example.com',
            'password' => 'password',
            'role' => 'admin',
        ], $owner);
        app(UserService::class)->transferOwnership($owner, $this->colleague->id);

        expect(participantFor($hidden, $created)?->joined_via_role)->toBeTrue()
            ->and(participantFor($hidden, $this->colleague)?->role)->toBe('admin');
    });
});

describe('creator deletion', function () {
    test('conversations survive the deletion of their creator', function () {
        $this->user->delete();

        $group = $this->group->fresh();

        expect($group)->not->toBeNull()
            ->and($group->created_by)->toBeNull()
            ->and($group->creator)->toBeNull();

        $this->actingAs($this->colleague)
            ->get(route('chat.show', $group))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('conversation.created_by', null));
    });

    test('the creator loses admin rights once they leave', function () {
        $third = conversationTeamMember($this->team);
        $this->chat->addParticipants($this->group, [$third->id], $this->user);

        $this->chat->leaveConversation($this->group, $this->user);

        $this->actingAs($this->user)
            ->delete(route('conversations.participants.destroy', [$this->group, $third]))
            ->assertForbidden();
    });
});

describe('sidebar ordering', function () {
    test('direct conversations and groups are ordered together by latest activity, falling back to creation time', function () {
        $third = User::factory()->create(['team_id' => $this->team->id]);
        $fourth = User::factory()->create(['team_id' => $this->team->id]);

        $this->travelTo(now()->subDays(3));
        $old = $this->chat->findOrCreateDirect($this->user, $this->colleague);
        $this->travelBack();

        $this->travelTo(now()->subDays(2));
        $active = $this->chat->findOrCreateDirect($this->user, $third);
        $this->travelBack();

        $this->travelTo(now()->subDay());
        $recentEmpty = $this->chat->findOrCreateDirect($this->user, $fourth);
        $this->travelBack();

        // The oldest conversation gets the most recent message: it must come first, even though
        // messages in other conversations have higher ids than its creation would suggest.
        $this->travelTo(now()->subDays(2)->addHour());
        conversationMessage($active, $third, 'Earlier');
        $this->travelBack();

        conversationMessage($old, $this->colleague, 'Latest');

        $this->actingAs($this->user)
            ->getJson(route('conversations.direct'))
            ->assertJsonPath('data.0.id', $old->id)
            ->assertJsonPath('data.1.id', $this->group->id)
            ->assertJsonPath('data.2.id', $recentEmpty->id)
            ->assertJsonPath('data.3.id', $active->id);
    });
});

describe('read status', function () {
    test('read endpoint marks the conversation as read up to the given message and never moves backwards', function () {
        $earlier = conversationMessage($this->group, $this->user, 'Earlier');
        $latest = conversationMessage($this->group, $this->user, 'Catch up');

        $this->actingAs($this->colleague)
            ->postJson(route('conversations.read', $this->group), ['message_id' => $latest->id])
            ->assertNoContent();

        expect(participantFor($this->group, $this->colleague)->last_read_message_id)->toBe($latest->id);

        $this->actingAs($this->colleague)
            ->postJson(route('conversations.read', $this->group), ['message_id' => $earlier->id])
            ->assertNoContent();

        expect(participantFor($this->group, $this->colleague)->last_read_message_id)->toBe($latest->id);
    });

    test('sidebar unread count only counts others non system messages after the last read one', function () {
        conversationMessage($this->group, $this->user, 'One');
        $read = conversationMessage($this->group, $this->user, 'Two');

        $this->actingAs($this->colleague)
            ->getJson(route('conversations.direct'))
            ->assertJsonPath('data.0.unread_count', 2)
            ->assertJsonPath('data.0.last_read_message_id', null);

        participantFor($this->group, $this->colleague)->update(['last_read_message_id' => $read->id]);

        conversationMessage($this->group, $this->user, 'Unread 1');
        conversationMessage($this->group, $this->user, 'Unread 2');
        conversationMessage($this->group, $this->colleague, 'Own message');
        conversationMessage($this->group, $this->user, 'Joined', ['type' => 'system']);

        $this->actingAs($this->colleague)
            ->getJson(route('conversations.direct'))
            ->assertJsonPath('data.0.id', $this->group->id)
            ->assertJsonPath('data.0.unread_count', 2)
            ->assertJsonPath('data.0.last_read_message_id', $read->id);
    });

    test('sending a message marks it as read for the sender', function () {
        $response = $this->actingAs($this->user)
            ->postJson(route('conversations.messages.store', $this->group), ['body' => 'Mine'])
            ->assertCreated();

        expect(participantFor($this->group, $this->user)->last_read_message_id)->toBe($response->json('id'));
    });
});

describe('team integration', function () {
    test('creating a team creates a public general channel, where the creator has no special rights', function () {
        $creator = User::factory()->create(['role' => 'member']);

        $team = app(TeamService::class)->create('Marketing', $creator);

        $channel = Conversation::query()
            ->where('team_id', $team->id)
            ->where('type', 'channel')
            ->where('name', 'general')
            ->first();

        expect($channel)->not->toBeNull()
            ->and($channel->is_private)->toBeFalse()
            ->and(participantFor($channel, $creator)?->role)->toBe('member');
    });

    test('joining a team adds the member to its public channels only', function () {
        $public = conversationChannel($this->team, 'announcements', $this->user);
        $private = conversationChannel($this->team, 'leads', $this->user, private: true);

        $newcomer = User::factory()->create();
        app(TeamService::class)->addMember($this->team, $newcomer);

        expect(participantFor($public, $newcomer))->not->toBeNull()
            ->and(participantFor($private, $newcomer))->toBeNull();
    });

    test('deleting a team deletes the attachments of its tasks and channel messages', function () {
        Storage::fake('local');

        $channel = conversationChannel($this->team, 'files', $this->user);

        $chatMessage = $this->chat->sendMessage($channel, [
            'attachments' => [UploadedFile::fake()->create('spec.pdf', 10, 'application/pdf')],
        ], $this->user);
        $chatAttachment = $chatMessage->attachments->first();

        $task = Task::factory()->create(['team_id' => $this->team->id]);
        $taskPath = UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')->store('attachments', 'local');
        $taskAttachment = $task->attachments()->create([
            'user_id' => $this->user->id,
            'path' => $taskPath,
            'filename' => 'brief.pdf',
            'mime_type' => 'application/pdf',
            'size' => 10,
        ]);

        $groupMessage = $this->chat->sendMessage($this->group, [
            'attachments' => [UploadedFile::fake()->create('keep.pdf', 10, 'application/pdf')],
        ], $this->user);
        $groupAttachment = $groupMessage->attachments->first();

        app(TeamService::class)->delete($this->team);

        expect(Attachment::find($chatAttachment->id))->toBeNull()
            ->and(Attachment::find($taskAttachment->id))->toBeNull()
            ->and(Attachment::find($groupAttachment->id))->not->toBeNull();

        Storage::disk('local')->assertMissing($chatAttachment->path);
        Storage::disk('local')->assertMissing($taskPath);
        Storage::disk('local')->assertExists($groupAttachment->path);
    });

    test('removing a member from a team removes them from its channels', function () {
        $channel = conversationChannel($this->team, 'announcements', $this->user);

        expect(participantFor($channel, $this->colleague))->not->toBeNull();

        app(TeamService::class)->removeMember($this->team, $this->colleague);

        expect(participantFor($channel, $this->colleague))->toBeNull()
            ->and(participantFor($this->group, $this->colleague))->not->toBeNull();
    });
});

describe('channel access pruning', function () {
    test('demoting an admin removes them from the channels of teams they do not belong to', function () {
        $admin = User::factory()->create(['role' => 'admin']);

        $ownChannel = conversationChannel($this->team, 'own', $this->user);
        // Privileged users are auto-joined to the public channels of every team.
        $foreignChannel = conversationChannel($this->otherTeam, 'foreign', $this->outsider);
        $directWithOutsider = $this->chat->findOrCreateDirect($admin, $this->outsider);

        expect(participantFor($ownChannel, $admin))->not->toBeNull()
            ->and(participantFor($foreignChannel, $admin))->not->toBeNull();

        app(TeamService::class)->demoteToMember($admin, $this->team);

        expect(participantFor($ownChannel, $admin))->not->toBeNull()
            ->and(participantFor($foreignChannel, $admin))->toBeNull()
            ->and(participantFor($directWithOutsider, $admin))->not->toBeNull();
    });

    test('removing a privileged user from a team keeps their channel access', function () {
        $admin = conversationTeamMember($this->team, ['role' => 'admin']);
        $channel = conversationChannel($this->team, 'announcements', $this->user);

        app(TeamService::class)->removeMember($this->team, $admin);

        expect(participantFor($channel, $admin))->not->toBeNull();
    });
});

describe('admin succession', function () {
    test('the earliest joined participant becomes admin when the last admin leaves', function () {
        $late = User::factory()->create(['team_id' => $this->team->id]);
        $this->chat->addParticipants($this->group, [$late->id], $this->user);
        participantFor($this->group, $late)->update(['joined_at' => now()->subYear()]);
        participantFor($this->group, $this->colleague)->update(['joined_at' => now()->subMonth()]);

        $this->chat->leaveConversation($this->group, $this->user);

        expect(participantFor($this->group, $late)->role)->toBe('admin')
            ->and(participantFor($this->group, $this->colleague)->role)->toBe('member');
    });

    test('ties on the join date are broken by participant id', function () {
        $third = User::factory()->create(['team_id' => $this->team->id]);
        $this->chat->addParticipants($this->group, [$third->id], $this->user);
        $this->group->participants()->update(['joined_at' => now()->subDay()]);

        $this->chat->leaveConversation($this->group, $this->user);

        expect(participantFor($this->group, $this->colleague)->role)->toBe('admin')
            ->and(participantFor($this->group, $third)->role)->toBe('member');
    });

    test('no one is promoted while another admin remains', function () {
        $third = User::factory()->create(['team_id' => $this->team->id]);
        $this->chat->addParticipants($this->group, [$third->id], $this->user);
        participantFor($this->group, $third)->update(['role' => 'admin']);

        $this->chat->leaveConversation($this->group, $this->user);

        expect(participantFor($this->group, $this->colleague)->role)->toBe('member')
            ->and(participantFor($this->group, $third)->role)->toBe('admin');
    });

    test('direct conversations never get an admin', function () {
        $direct = $this->chat->findOrCreateDirect($this->user, $this->colleague);

        expect(participantFor($direct, $this->user)->role)->toBe('member')
            ->and(participantFor($direct, $this->colleague)->role)->toBe('member');

        $this->chat->ensureAdmin($direct);

        expect($direct->participants()->where('role', 'admin')->exists())->toBeFalse();
    });

    test('channels never promote anyone: their rights come from the instance role', function () {
        $channel = conversationChannel($this->team, 'announcements', $this->colleague);

        app(TeamService::class)->removeMember($this->team, $this->colleague);

        expect(participantFor($channel, $this->colleague))->toBeNull()
            ->and($channel->participants()->where('role', 'admin')->exists())->toBeFalse();
    });

    test('deleting a user promotes a new admin in their conversations', function (Closure $delete) {
        $delete->call($this);

        expect(User::find($this->user->id))->toBeNull()
            ->and(participantFor($this->group, $this->colleague)->role)->toBe('admin');
    })->with([
        'through the user service' => fn () => app(UserService::class)->delete($this->user),
        'through their own account deletion' => fn () => $this->actingAs($this->user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('home')),
    ]);
});

test('only participants can join a conversation channel and users only their own channel', function () {
    $conversationChannel = Broadcast::driver()->getChannels()->get('conversation.{conversationId}');
    $userChannel = Broadcast::driver()->getChannels()->get('user.{userId}');

    expect($conversationChannel)->not->toBeNull()
        ->and($conversationChannel($this->user, $this->group->id))->toBeTrue()
        ->and($conversationChannel($this->colleague, $this->group->id))->toBeTrue()
        ->and($conversationChannel($this->outsider, $this->group->id))->toBeFalse()
        ->and($userChannel($this->user, $this->user->id))->toBeTrue()
        ->and($userChannel($this->user, $this->colleague->id))->toBeFalse();
});

function participantFor(Conversation $conversation, User $user): ?ConversationParticipant
{
    return ConversationParticipant::query()
        ->where('conversation_id', $conversation->id)
        ->where('user_id', $user->id)
        ->first();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function conversationTeamMember(Team $team, array $attributes = []): User
{
    $user = User::factory()->create(['team_id' => $team->id, ...$attributes]);
    TeamMembership::create(['team_id' => $team->id, 'user_id' => $user->id]);

    return $user;
}

function conversationChannel(Team $team, string $name, User $creator, bool $private = false): Conversation
{
    return app(ChatService::class)->createConversation([
        'type' => 'channel',
        'name' => $name,
        'team_id' => $team->id,
        'is_private' => $private,
    ], $creator);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function conversationMessage(Conversation $conversation, User $author, string $body, array $attributes = []): Message
{
    return Message::create([
        'conversation_id' => $conversation->id,
        'user_id' => $author->id,
        'body' => $body,
        ...$attributes,
    ]);
}
