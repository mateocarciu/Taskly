<?php

use App\Events\UserPresenceChanged;
use App\Jobs\AnnouncePresenceDeparture;
use App\Jobs\RecordPresenceArrival;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\UserPresence;
use App\Services\ChatService;
use App\Services\PresenceService;
use App\Services\SocketChannelService;
use App\Services\UserService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Reverb\Events\ChannelCreated;
use Laravel\Reverb\Events\ChannelRemoved;
use Laravel\Reverb\Protocols\Pusher\Channels\Channel;
use Laravel\Reverb\Protocols\Pusher\Channels\ChannelBroker;
use Laravel\Reverb\Protocols\Pusher\Contracts\ChannelConnectionManager;
use Laravel\Reverb\Protocols\Pusher\Managers\ArrayChannelConnectionManager;
use Pusher\ApiErrorException;
use Pusher\Pusher;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 12:00:30'));

    // Stands in for Reverb's HTTP API: the users in `connected` hold their channel,
    // and every call throws while `isDown` is set.
    $this->sockets = new class extends SocketChannelService
    {
        /** @var list<int> */
        public array $connected = [];

        public bool $isDown = false;

        public function isUserConnected(int $userId): bool
        {
            return in_array($userId, $this->connectedUserIds(), true);
        }

        public function connectedUserIds(): array
        {
            if ($this->isDown) {
                throw new ApiErrorException('Reverb is unreachable.');
            }

            return $this->connected;
        }
    };
    app()->instance(SocketChannelService::class, $this->sockets);

    $this->team = Team::factory()->create();
    $this->user = presenceMember($this->team);
    $this->colleague = presenceMember($this->team);
    $this->teammate = presenceMember($this->team);
    $this->stranger = presenceMember(Team::factory()->create());

    $this->chat = app(ChatService::class);
    $this->chat->findOrCreateDirect($this->user, $this->colleague);
    $this->presence = app(PresenceService::class);

    presenceOnline($this->colleague);
    presenceOnline($this->teammate);
});

function presenceMember(Team $team): User
{
    $user = User::factory()->create(['team_id' => $team->id]);
    TeamMembership::create(['team_id' => $team->id, 'user_id' => $user->id]);

    return $user;
}

function presenceOnline(User $user, ?CarbonInterface $connectedAt = null): void
{
    UserPresence::query()->updateOrCreate(['user_id' => $user->id], [
        'last_seen_at' => $connectedAt ?? now(),
        'connected_at' => $connectedAt ?? now(),
    ]);
}

function presenceOffline(User $user, CarbonInterface $lastSeen): void
{
    UserPresence::query()->updateOrCreate(['user_id' => $user->id], ['last_seen_at' => $lastSeen, 'connected_at' => null]);
}

/**
 * @param  list<int>  $watchedIds
 */
function presenceSnapshot(User $user, array $watchedIds = []): TestResponse
{
    return test()->actingAs($user)->postJson(route('presence.snapshot'), ['user_ids' => $watchedIds]);
}

/**
 * @return list<UserPresenceChanged>
 */
function presenceChanges(): array
{
    return Event::dispatched(UserPresenceChanged::class)->flatten()->all();
}

/**
 * @return list<string>
 */
function presenceChannelNames(UserPresenceChanged $event): array
{
    return array_map(fn (PrivateChannel $channel) => $channel->name, $event->broadcastOn());
}

function reverbChannel(string $name): Channel
{
    // Reverb's server registers this binding on start.
    app()->bindIf(ChannelConnectionManager::class, fn () => new ArrayChannelConnectionManager);

    return ChannelBroker::create($name);
}

describe('snapshot', function () {
    test('only shows the presence of people sharing a conversation with the user', function () {
        $member = presenceMember($this->team);
        $group = $this->chat->createConversation(['type' => 'group', 'name' => 'Launch squad', 'user_ids' => [$member->id]], $this->user);
        presenceOnline($this->user);
        presenceOnline($member);
        presenceOffline($this->stranger, now()->subMinutes(5));

        presenceSnapshot($this->user, [$this->stranger->id])
            ->assertOk()
            ->assertJsonPath('online_user_ids', [$this->colleague->id, $member->id])
            ->assertJsonPath('last_seen', []);

        $this->chat->leaveConversation($group, $member);

        presenceSnapshot($this->user)->assertJsonPath('online_user_ids', [$this->colleague->id]);
    });

    test('returns the last seen of watched offline contacts, minute-rounded, within seven days', function () {
        [$recent, $old, $unwatched] = [presenceMember($this->team), presenceMember($this->team), presenceMember($this->team)];
        $this->chat->createConversation(['type' => 'group', 'name' => 'Launch squad', 'user_ids' => [$recent->id, $old->id, $unwatched->id]], $this->user);
        presenceOffline($recent, CarbonImmutable::parse('2026-12-17 11:42:59'));
        presenceOffline($old, now()->subDays(PresenceService::LAST_SEEN_DAYS)->subMinute());
        presenceOffline($unwatched, now()->subHour());

        presenceSnapshot($this->user, [$this->colleague->id, $recent->id, $old->id])
            ->assertOk()
            ->assertJsonPath('last_seen', [$recent->id => '2026-12-17T11:42:00+00:00']);
    });

    test('validates the watched ids', function (mixed $ids, string $error) {
        $this->actingAs($this->user)
            ->postJson(route('presence.snapshot'), ['user_ids' => $ids])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($error);
    })->with([
        'not a list' => ['all', 'user_ids'],
        'not an integer' => [['abc'], 'user_ids.0'],
        'a duplicate' => [[5, 5], 'user_ids.0'],
        'more than 100' => [range(1, 101), 'user_ids'],
    ]);

    test('rejects guests', function () {
        $this->postJson(route('presence.snapshot'))->assertUnauthorized();
    });
});

describe('socket events', function () {
    test('queue the arrival and the delayed departure check of a user channel', function () {
        Queue::fake();
        $channel = reverbChannel('private-user.'.$this->user->id);

        ChannelCreated::dispatch($channel);
        ChannelRemoved::dispatch($channel);

        Queue::assertPushed(RecordPresenceArrival::class, fn (RecordPresenceArrival $job) => $job->userId === $this->user->id);
        Queue::assertPushed(AnnouncePresenceDeparture::class, fn (AnnouncePresenceDeparture $job) => $job->userId === $this->user->id
            && $job->disconnectedAt->equalTo(now())
            && $job->delay->equalTo(now()->addSeconds(PresenceService::DEPARTURE_GRACE_SECONDS)));
    });

    test('are ignored for any other channel', function (string $channel) {
        Queue::fake();

        ChannelCreated::dispatch(reverbChannel($channel));
        ChannelRemoved::dispatch(reverbChannel($channel));

        Queue::assertNothingPushed();
    })->with(['private-conversation.5', 'private-user.5.typing', 'user.5', 'presence-user.5']);
});

describe('arrival', function () {
    test('is recorded and sent once to the online contacts and the user', function () {
        Event::fake([UserPresenceChanged::class]);
        $this->sockets->connected = [$this->user->id];

        $this->presence->arrive($this->user->id);
        // A second tab or a reload: the connection time moves past any pending departure.
        $this->travel(2)->seconds();
        $this->presence->arrive($this->user->id);

        $changes = presenceChanges();
        expect(UserPresence::find($this->user->id)->connected_at->equalTo(now()))->toBeTrue()
            ->and($changes)->toHaveCount(1)
            ->and(presenceChannelNames($changes[0]))->toBe(['private-user.'.$this->colleague->id, 'private-user.'.$this->user->id])
            ->and($changes[0]->broadcastWith())->toBe(['user_id' => $this->user->id, 'online' => true, 'last_seen_at' => null]);
    });

    test('is not recorded when Reverb does not hold the channel', function () {
        Event::fake([UserPresenceChanged::class]);

        $this->presence->arrive($this->user->id);

        Event::assertNotDispatched(UserPresenceChanged::class);
        expect(UserPresence::find($this->user->id))->toBeNull();
    });
});

describe('departure', function () {
    test('ends the presence at the disconnection time and is sent once', function () {
        presenceOnline($this->user, CarbonImmutable::parse('2026-12-17 11:00:00'));
        $disconnectedAt = CarbonImmutable::parse('2026-12-17 12:00:58');
        $this->travel(PresenceService::DEPARTURE_GRACE_SECONDS + 30)->seconds();
        Event::fake([UserPresenceChanged::class]);

        $this->presence->depart($this->user->id, $disconnectedAt);
        $this->presence->depart($this->user->id, $disconnectedAt);

        $changes = presenceChanges();
        $presence = UserPresence::find($this->user->id);
        expect($presence->connected_at)->toBeNull()
            ->and($presence->last_seen_at->equalTo($disconnectedAt))->toBeTrue()
            ->and($changes)->toHaveCount(1)
            ->and(presenceChannelNames($changes[0]))->toBe(['private-user.'.$this->colleague->id])
            ->and($changes[0]->broadcastWith())->toBe(['user_id' => $this->user->id, 'online' => false, 'last_seen_at' => '2026-12-17T12:00:00+00:00']);
    });

    test('is skipped while the user may still be connected', function (Closure $state) {
        Exceptions::fake();
        presenceOnline($this->user, now()->subMinute());
        $state($this->sockets, $this->user);
        Event::fake([UserPresenceChanged::class]);

        $this->presence->depart($this->user->id, CarbonImmutable::now());

        Event::assertNotDispatched(UserPresenceChanged::class);
        expect(UserPresence::find($this->user->id)->connected_at)->not->toBeNull();
    })->with([
        'Reverb still holds the channel' => [fn (SocketChannelService $sockets, User $user) => $sockets->connected = [$user->id]],
        'Reverb is unreachable' => [fn (SocketChannelService $sockets) => $sockets->isDown = true],
        'the user reconnected after the disconnection' => [fn (SocketChannelService $sockets, User $user) => presenceOnline($user, now()->addSeconds(2))],
    ]);
});

describe('reconcile', function () {
    test('records missing arrivals and queues the departure of stale online users', function () {
        Queue::fake([AnnouncePresenceDeparture::class]);
        Event::fake([UserPresenceChanged::class]);
        $this->sockets->connected = [$this->user->id, $this->colleague->id];

        $this->presence->reconcile();

        expect(UserPresence::find($this->user->id)->connected_at->equalTo(now()))->toBeTrue()
            ->and(array_map(fn (UserPresenceChanged $event) => $event->userId, presenceChanges()))->toBe([$this->user->id]);
        Queue::assertPushed(AnnouncePresenceDeparture::class, 1);
        Queue::assertPushed(AnnouncePresenceDeparture::class, fn (AnnouncePresenceDeparture $job) => $job->userId === $this->teammate->id);
    });

    test('does nothing while Reverb is unreachable', function () {
        Exceptions::fake();
        Queue::fake([AnnouncePresenceDeparture::class]);
        Event::fake([UserPresenceChanged::class]);
        $this->sockets->isDown = true;

        $this->presence->reconcile();

        Queue::assertNothingPushed();
        Event::assertNotDispatched(UserPresenceChanged::class);
        expect(UserPresence::query()->whereNotNull('connected_at')->count())->toBe(2);
    });
});

test('deleting a user tells their online contacts they went', function () {
    presenceOnline($this->user);
    Event::fake([UserPresenceChanged::class]);

    app(UserService::class)->delete($this->colleague);

    $changes = presenceChanges();
    expect(UserPresence::find($this->colleague->id))->toBeNull()
        ->and($changes)->toHaveCount(1)
        ->and(presenceChannelNames($changes[0]))->toBe(['private-user.'.$this->user->id])
        ->and($changes[0]->broadcastWith())->toBe(['user_id' => $this->colleague->id, 'online' => false, 'last_seen_at' => null]);
});

test('reads who is connected from the user channels Reverb holds', function (string $body, Closure $read, mixed $expected, string $path) {
    $handler = new MockHandler([new Response(200, ['Content-Type' => 'application/json'], $body)]);
    $pusher = new Pusher('key', 'secret', 'app', ['host' => 'reverb.test', 'port' => 8080, 'scheme' => 'http'], new Client([
        'handler' => HandlerStack::create($handler),
    ]));
    Broadcast::extend('reverb', fn () => new PusherBroadcaster($pusher));
    Broadcast::purge('reverb');

    expect($read(new SocketChannelService))->toBe($expected)
        ->and($handler->getLastRequest()->getUri()->getPath())->toBe($path);
})->with([
    'user channels only' => ['{"channels":{"private-user.5":{},"private-user.5.typing":{},"private-user.12":{}}}', fn (SocketChannelService $sockets) => $sockets->connectedUserIds(), [5, 12], '/apps/app/channels'],
    // Reverb's API sends an empty channel list as an array, not an object.
    'no channel' => ['{"channels":[]}', fn (SocketChannelService $sockets) => $sockets->connectedUserIds(), [], '/apps/app/channels'],
    'an occupied user channel' => ['{"occupied":true}', fn (SocketChannelService $sockets) => $sockets->isUserConnected(5), true, '/apps/app/channels/private-user.5'],
    'a vacant user channel' => ['{"occupied":false}', fn (SocketChannelService $sockets) => $sockets->isUserConnected(5), false, '/apps/app/channels/private-user.5'],
    'a user channel Reverb says nothing about' => ['{}', fn (SocketChannelService $sockets) => $sockets->isUserConnected(5), false, '/apps/app/channels/private-user.5'],
]);
