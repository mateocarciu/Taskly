<?php

namespace App\Services;

use App\Events\UserPresenceChanged;
use App\Jobs\AnnouncePresenceDeparture;
use App\Models\User;
use App\Models\UserPresence;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Who is online: a user is online while their private channel `user.{id}` is occupied
 * on Reverb, which every app page holds. Reverb's channel events announce arrivals and
 * departures (TrackSocketPresence), reconcile() repairs what they miss.
 *
 * The privacy rule lives here only: a user sees the presence of the people they share
 * at least one conversation with, re-checked on every snapshot and every broadcast.
 */
class PresenceService
{
    public const DEPARTURE_GRACE_SECONDS = 5;

    public const LAST_SEEN_DAYS = 7;

    public const BROADCAST_CHUNK_SIZE = 100;

    public function __construct(private readonly SocketChannelService $sockets) {}

    /**
     * The user's channel was opened on a Reverb node. A failed subscription opens it too,
     * for an instant, so the arrival is only recorded once Reverb confirms the channel is
     * still occupied: anyone could otherwise make a user look online.
     */
    public function arrive(int $userId): void
    {
        if ($this->isConnected($userId) === true && User::query()->whereKey($userId)->exists()) {
            $this->recordArrival($userId);
        }
    }

    /**
     * The user's channel was closed on a Reverb node: they went offline unless another
     * tab, device or node still holds it, or the page they reloaded took it back. When
     * Reverb cannot tell, nothing changes until reconcile() can.
     *
     * Only a presence older than the disconnection ends, in one conditional update, so a
     * departure is announced once, and never after an arrival that followed it.
     */
    public function depart(int $userId, CarbonImmutable $disconnectedAt): void
    {
        if ($this->isConnected($userId) !== false) {
            return;
        }

        $departed = UserPresence::query()
            ->whereKey($userId)
            ->where('connected_at', '<=', $disconnectedAt)
            ->update(['connected_at' => null, 'last_seen_at' => $disconnectedAt]);

        if ($departed > 0) {
            $this->broadcastChange($userId, false, $this->toMinute($disconnectedAt));
        }
    }

    /**
     * Aligns the presence with the channels Reverb holds, for the events it never sent: a
     * restart or crash forgets its channels silently. Arrivals are recorded at once, and
     * departures checked after the usual grace, since most users dropped by a restart
     * reconnect within it.
     * Does nothing while Reverb is unreachable.
     */
    public function reconcile(): void
    {
        $connectedIds = rescue(fn (): array => $this->sockets->connectedUserIds());

        if ($connectedIds === null) {
            return;
        }

        $now = CarbonImmutable::now();
        $onlineIds = UserPresence::query()
            ->whereNotNull('connected_at')
            ->pluck('user_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        User::query()
            ->whereKey(array_diff($connectedIds, $onlineIds))
            ->pluck('id')
            ->each(fn (mixed $userId) => $this->recordArrival((int) $userId));

        foreach (array_diff($onlineIds, $connectedIds) as $userId) {
            AnnouncePresenceDeparture::dispatch($userId, $now)
                ->delay($now->addSeconds(self::DEPARTURE_GRACE_SECONDS));
        }
    }

    /**
     * The presence of the user's contacts: who is online, and when each watched contact
     * who is offline was last seen, rounded down to the minute and only within
     * LAST_SEEN_DAYS. Other ids are silently dropped.
     *
     * @param  list<int>  $watchedIds
     * @return array{online_user_ids: list<int>, last_seen: array<int, string>}
     */
    public function snapshot(User $user, array $watchedIds): array
    {
        return [
            'online_user_ids' => $this->onlineContactIds($user->id),
            'last_seen' => $this->lastSeen($user->id, $watchedIds),
        ];
    }

    /**
     * The user is about to be deleted: their online contacts see them go, with no last
     * activity left to show. Must run before the deletion, whose cascades end the
     * conversations that make them contacts.
     */
    public function forget(int $userId): void
    {
        if (UserPresence::query()->whereKey($userId)->exists()) {
            $this->broadcastChange($userId, false, null);
        }
    }

    /**
     * Marks the user online, and tells their online contacts when they were offline.
     *
     * A user already online gets a fresh connection time all the same: a departure
     * checked before this arrival must not end the presence it now stands for.
     */
    private function recordArrival(int $userId): void
    {
        $now = CarbonImmutable::now();

        UserPresence::query()->insertOrIgnore([
            'user_id' => $userId,
            'last_seen_at' => $now,
            'connected_at' => null,
        ]);

        $values = ['connected_at' => $now, 'last_seen_at' => $now];

        $arrived = UserPresence::query()
            ->whereKey($userId)
            ->whereNull('connected_at')
            ->update($values);

        if ($arrived > 0) {
            // The user's own pages hear of it too: only online users get pushes, so the
            // snapshot they fetched before this arrival may already be out of date.
            $this->broadcastChange($userId, true, null, includeSelf: true);

            return;
        }

        UserPresence::query()->whereKey($userId)->update($values);
    }

    /**
     * Null when Reverb cannot be reached: the failure is reported, and the caller decides.
     */
    private function isConnected(int $userId): ?bool
    {
        return rescue(fn (): bool => $this->sockets->isUserConnected($userId));
    }

    /**
     * @return list<int>
     */
    private function onlineContactIds(int $userId): array
    {
        return UserPresence::query()
            ->whereIn('user_id', $this->contactsQuery($userId))
            ->whereNotNull('connected_at')
            ->orderBy('user_id')
            ->pluck('user_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @param  list<int>  $watchedIds
     * @return array<int, string>
     */
    private function lastSeen(int $userId, array $watchedIds): array
    {
        if ($watchedIds === []) {
            return [];
        }

        return UserPresence::query()
            ->whereIn('user_id', $watchedIds)
            ->whereIn('user_id', $this->contactsQuery($userId))
            ->whereNull('connected_at')
            ->where('last_seen_at', '>=', CarbonImmutable::now()->subDays(self::LAST_SEEN_DAYS))
            ->get(['user_id', 'last_seen_at'])
            ->mapWithKeys(fn (UserPresence $presence): array => [
                (int) $presence->user_id => $this->toMinute($presence->last_seen_at),
            ])
            ->all();
    }

    /**
     * Tells the user's online contacts, and no one else but the user. A failure to queue the broadcast
     * (or to send it, on the sync queue) is reported rather than thrown: presence is best
     * effort, and the change already saved must stand. A Reverb outage is the queue
     * worker's concern.
     */
    private function broadcastChange(int $userId, bool $online, ?string $lastSeenAt, bool $includeSelf = false): void
    {
        $recipientIds = $this->onlineContactIds($userId);

        if ($includeSelf) {
            $recipientIds[] = $userId;
        }

        foreach (array_chunk($recipientIds, self::BROADCAST_CHUNK_SIZE) as $chunk) {
            // The closure returns nothing on purpose: PendingBroadcast sends from its
            // destructor, which must run inside rescue() for a failure to be caught.
            rescue(function () use ($userId, $online, $lastSeenAt, $chunk): void {
                broadcast(new UserPresenceChanged($userId, $online, $lastSeenAt, $chunk));
            });
        }
    }

    private function toMinute(CarbonInterface $at): string
    {
        return $at->toImmutable()->startOfMinute()->toIso8601String();
    }

    /**
     * The ids of the user's contacts, with duplicates: one row per shared conversation.
     */
    private function contactsQuery(int $userId): QueryBuilder
    {
        return DB::table('conversation_participants as mine')
            ->join('conversation_participants as theirs', fn (JoinClause $join) => $join
                ->on('theirs.conversation_id', '=', 'mine.conversation_id')
                ->on('theirs.user_id', '<>', 'mine.user_id'))
            ->where('mine.user_id', $userId)
            ->select('theirs.user_id');
    }
}
